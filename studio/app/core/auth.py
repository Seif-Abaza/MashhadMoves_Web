"""مصادقة المنتج (Email/Password). التطبيق يبدأ بوضع Demo."""

from dataclasses import dataclass

import requests

from ..config import API_PATHS, api_base_url
from .tls import ca_bundle


class AuthError(Exception):
    pass


@dataclass
class Session:
    demo: bool = True
    email: str = ""
    token: str = ""


def login(email: str, password: str) -> Session:
    try:
        server_url = f"{api_base_url()}{API_PATHS['login']}"
        r = requests.post(
            server_url,
            json={"email": email, "password": password,"from": "studio"},
            headers={"Accept": "application/json"},
            timeout=15,
            verify=ca_bundle(),
        )
    except requests.RequestException as e:
        raise AuthError("تعذّر الاتصال بخادم المصادقة") from e
    if r.status_code in (401, 403, 422):
        raise AuthError(
            "البريد الإلكتروني أو كلمة المرور غير صحيحة، أو الحساب ليس حساب منتج"
        )
    try:
        r.raise_for_status()
        token = r.json()["token"]
    except (requests.RequestException, KeyError, ValueError) as e:
        raise AuthError("استجابة غير متوقعة من الخادم") from e
    return Session(demo=False, email=email, token=token)
