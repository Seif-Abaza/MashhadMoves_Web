"""عميل API الخادم: قوائم الاختيار (للقراءة فقط) وإرسال المحتوى بحساب المنتج."""

import mimetypes
from contextlib import ExitStack
from pathlib import Path
from typing import Any

import requests

from ..config import API_PATHS, api_base_url
from .auth import AuthError, Session
from .tls import ca_bundle


class ApiError(Exception):
    pass


def _headers(s: Session) -> dict[str, str]:
    return {"Authorization": f"Bearer {s.token}", "Accept": "application/json"}


def _check(r: requests.Response) -> dict[str, Any]:
    if r.status_code in (401, 403):
        raise AuthError("انتهت الجلسة أو لا تملك صلاحية المنتج — أعد تسجيل الدخول")
    body: dict[str, Any]
    try:
        body = r.json()
    except ValueError:
        body = {}
    # الخادم القديم يعيد HTTP 200 مع {"status":400,"errors":[...]} — نتعامل مع الحالتين
    ok = r.status_code < 400 and body.get("status", 200) in (200, 201)
    if not ok:
        errs = body.get("errors") or body.get("message") or r.text[:300]
        if isinstance(errs, dict):
            errs = [
                m for v in errs.values() for m in (v if isinstance(v, list) else [v])
            ]
        if isinstance(errs, list):
            errs = "\n".join(map(str, errs))
        raise ApiError(str(errs))
    return body


def fetch_lookups(session: Session) -> dict[str, list[Any]]:
    """يعيد {types, channels, categories, languages, casts} — المنتج يختار منها فقط."""
    out: dict[str, list[Any]] = {}
    for key in ("types", "channels", "categories", "languages", "casts"):
        r = requests.get(
            f"{api_base_url()}{API_PATHS[key]}",
            headers=_headers(session),
            timeout=20,
            verify=ca_bundle(),
        )
        out[key] = _check(r).get("data", [])
    return out


def submit_content(
    session: Session, fields: dict[str, Any], files: dict[str, Any]
) -> dict[str, Any]:
    data: list[tuple[str, str]] = []
    for k, v in fields.items():
        if isinstance(v, (list, tuple)):
            data += [(f"{k}[]", str(x)) for x in v]
        else:
            data.append((k, str(v)))
    parts: list[tuple[str, tuple[str, Any, str]]] = []
    with ExitStack() as stack:
        for k, p in files.items():
            fh = stack.enter_context(open(p, "rb"))
            ctype = (
                "application/vnd.apple.mpegurl"
                if str(p).endswith(".m3u8")
                else (mimetypes.guess_type(str(p))[0] or "application/octet-stream")
            )
            parts.append((k, (Path(p).name, fh, ctype)))
        try:
            r = requests.post(
                f"{api_base_url()}{API_PATHS['videos']}",
                headers=_headers(session),
                data=data,
                files=parts,
                timeout=(10, 300),
                verify=ca_bundle(),
            )
        except requests.RequestException as e:
            raise ApiError("تعذّر الاتصال بالخادم") from e
    return _check(r)
