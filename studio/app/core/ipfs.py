"""عميل IPFS (Kubo RPC): فحص الاتصال، add+pin، تحقق دفعي، وخريطة CID قابلة للاستئناف."""

import json
import os
import socket
import threading
import time
from pathlib import Path
from typing import Any

import requests

from ..config import UPLOAD_RETRIES
from .tls import ca_bundle


class IpfsError(Exception):
    pass


class CidMap:
    """rel_path -> {cid, pinned}. آمنة للخيوط، وتُحفظ على القرص لدعم إعادة المحاولة دون إعادة التحويل.

    pinned=True تعني أن التثبيت تم التحقق منه فقط؛ ما رُفع ولم يُتحقق منه يُعاد رفعه (آمن: نفس المحتوى = نفس CID).
    """

    def __init__(self, path: Path):
        self.path = Path(path)
        self.data: dict[str, dict[str, Any]] = {}
        self._lock = threading.Lock()
        self._dirty = 0
        if self.path.exists():
            self.data = json.loads(self.path.read_text(encoding="utf-8"))

    def pinned(self, rel: str) -> bool:
        with self._lock:
            return bool(self.data.get(rel, {}).get("pinned"))

    def cid(self, rel: str) -> str:
        with self._lock:
            return str(self.data[rel]["cid"])

    def set(self, rel: str, cid: str, pinned: bool = True) -> None:
        with self._lock:
            self.data[rel] = {"cid": cid, "pinned": pinned}
            self._bump()

    def set_cid(self, rel: str, cid: str) -> None:
        self.set(rel, cid, False)

    def mark_pinned(self, rel: str) -> None:
        with self._lock:
            self.data[rel]["pinned"] = True
            self._bump()

    def save(self) -> None:
        with self._lock:
            self._save_locked()

    def _bump(self) -> None:
        self._dirty += 1
        if self._dirty >= 100:  # حفظ دوري بدل كتابة الملف مع كل مقطع
            self._save_locked()

    def _save_locked(self) -> None:
        self.path.write_text(
            json.dumps(self.data, indent=2, ensure_ascii=False), encoding="utf-8"
        )
        self._dirty = 0


class IpfsClient:
    def __init__(self, api_url: str, gateway_url: str):
        self.api = api_url
        self.gateway = gateway_url
        self.s = requests.Session()
        # The public gateway is HTTPS with a locally issued certificate; the
        # Kubo RPC itself stays plain HTTP on localhost/LAN.
        self.s.verify = ca_bundle()

    # ---- الاتصال ----
    def check_ready(self) -> None:
        try:
            socket.create_connection(("1.1.1.1", 443), timeout=5).close()
        except OSError as e:
            raise IpfsError("لا يوجد اتصال بالإنترنت") from e
        try:
            r = self.s.head(self.gateway, timeout=10, allow_redirects=True)
            if r.status_code >= 500:
                raise IpfsError(f"البوابة ترد بخطأ {r.status_code}")
        except requests.RequestException as e:
            raise IpfsError("تعذّر الاتصال ببوابة IPFS المضبوطة") from e
        try:
            self.s.post(f"{self.api}/api/v0/id", timeout=10).raise_for_status()
        except requests.RequestException as e:
            raise IpfsError("عقدة IPFS المحلية (Kubo) غير متاحة") from e

    # ---- العمليات ----
    def add(self, path: Path, pin: bool = True) -> str:
        with open(path, "rb") as fh:
            r = self.s.post(
                f"{self.api}/api/v0/add",
                params={
                    "cid-version": 1,
                    "raw-leaves": "true",
                    "pin": "true" if pin else "false",
                },
                files={"file": (os.path.basename(path), fh)},
                timeout=(10, 900),
            )
        r.raise_for_status()
        return str(json.loads(r.text.strip().splitlines()[-1])["Hash"])

    def is_pinned(self, cid: str) -> bool:
        r = self.s.post(
            f"{self.api}/api/v0/pin/ls",
            params={"arg": cid, "type": "recursive"},
            timeout=30,
        )
        return r.status_code == 200 and cid in r.json().get("Keys", {})

    def verify_pinned(self, cids: list[str]) -> set[str]:
        """تحقق دفعي (طلب واحد لكل 100 CID)، مع الرجوع للفحص الفردي إن فشل الطلب الدفعي."""
        ok: set[str] = set()
        cids = list(dict.fromkeys(cids))
        for i in range(0, len(cids), 100):
            chunk = cids[i : i + 100]
            try:
                r = self.s.post(
                    f"{self.api}/api/v0/pin/ls",
                    params=[("arg", c) for c in chunk] + [("type", "recursive")],
                    timeout=60,
                )
                if r.status_code == 200:
                    ok |= set(r.json().get("Keys", {}))
                    continue
            except requests.RequestException:
                pass
            for c in chunk:
                try:
                    if self.is_pinned(c):
                        ok.add(c)
                except requests.RequestException:
                    pass
        return ok

    def upload_pin(
        self, path: Path, verify: bool = False, retries: int = UPLOAD_RETRIES
    ) -> str:
        last: Exception | None = None
        for attempt in range(1, retries + 1):
            try:
                cid = self.add(path, pin=True)
                if verify and not self.is_pinned(cid):
                    raise IpfsError("فشل التحقق من التثبيت")
                return cid
            except (requests.RequestException, IpfsError, OSError) as e:
                last = e
                if attempt < retries:
                    time.sleep(2**attempt)
        raise IpfsError(f"{Path(path).name}: {last}")
