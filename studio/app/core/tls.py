"""TLS trust resolution for the studio's HTTPS calls.

Python ``requests`` ships its own CA bundle (certifi) and therefore does not
trust the mkcert CA installed in the operating-system store. This module
resolves a CA bundle that ``requests.verify`` accepts, so the studio can talk
to the locally issued HTTPS certificates used by the Laravel API and the IPFS
gateway without disabling certificate verification.
"""

from __future__ import annotations

import os
import shutil
import subprocess
from pathlib import Path

# app/core/tls.py -> parents[1] is the app package directory.
_BUNDLED_CA: Path = Path(__file__).resolve().parents[1] / "certs" / "mkcert-rootCA.pem"
_ENV_KEYS: tuple[str, ...] = ("VP_CA_BUNDLE", "REQUESTS_CA_BUNDLE", "SSL_CERT_FILE")


def _file_if_exists(value: str | None) -> str | None:
    """Expand a path from an environment variable when it points at a file.

    Args:
        value: Raw environment value, if any.

    Returns:
        The expanded absolute-style path string, or ``None`` when the value is
        empty or does not name an existing regular file.
    """
    if not value:
        return None
    candidate: Path = Path(value).expanduser()
    return str(candidate) if candidate.is_file() else None


def ca_bundle() -> str | bool:
    """Resolve a CA bundle suitable for the ``verify`` argument of requests.

    Resolution order: an explicit environment override, the CA bundled with
    the studio, the current user's mkcert CA, then ``True`` (requests' default
    certifi bundle). Certificate verification is never disabled.

    Returns:
        A path string to a CA bundle, or ``True`` to use the library default.
    """
    for key in _ENV_KEYS:
        resolved: str | None = _file_if_exists(os.environ.get(key))
        if resolved is not None:
            return resolved

    if _BUNDLED_CA.is_file():
        return str(_BUNDLED_CA)

    mkcert: str | None = shutil.which("mkcert")
    if mkcert is not None:
        try:
            result: subprocess.CompletedProcess[str] = subprocess.run(
                [mkcert, "-CAROOT"],
                capture_output=True,
                text=True,
                check=True,
                timeout=5,
            )
            root: Path = Path(result.stdout.strip()) / "rootCA.pem"
            if root.is_file():
                return str(root)
        except (subprocess.SubprocessError, OSError):
            pass

    return True
