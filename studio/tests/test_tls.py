"""Tests for local-CA trust used by the studio's HTTPS calls."""

from __future__ import annotations

import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import MagicMock, patch

from app.core import api, auth, tls
from app.core.ipfs import IpfsClient


class CaBundleTest(unittest.TestCase):
    """The resolver never disables verification and honours explicit config."""

    def test_explicit_environment_variable_wins(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            custom = Path(tmp) / "custom-ca.pem"
            custom.write_text("certificate", encoding="utf-8")
            with patch.dict(
                os.environ,
                {
                    "VP_CA_BUNDLE": str(custom),
                    "REQUESTS_CA_BUNDLE": "/does/not/exist.pem",
                    "SSL_CERT_FILE": "/also/missing.pem",
                },
            ):
                self.assertEqual(tls.ca_bundle(), str(custom))

    def test_missing_env_path_is_ignored(self) -> None:
        with patch.dict(
            os.environ,
            {
                "VP_CA_BUNDLE": "/does/not/exist.pem",
                "REQUESTS_CA_BUNDLE": "",
                "SSL_CERT_FILE": "",
            },
        ):
            self.assertNotEqual(tls.ca_bundle(), "/does/not/exist.pem")

    def test_bundled_ca_is_used_when_no_override(self) -> None:
        empty = {key: "" for key in tls._ENV_KEYS}
        with patch.dict(os.environ, empty):
            expected = str(tls._BUNDLED_CA) if tls._BUNDLED_CA.is_file() else True
            self.assertEqual(tls.ca_bundle(), expected)

    def test_verification_is_never_disabled(self) -> None:
        self.assertIsNot(tls.ca_bundle(), False)


class HttpsWiringTest(unittest.TestCase):
    """Every HTTPS call site passes the resolved CA bundle to requests."""

    def test_login_passes_verify(self) -> None:
        response = MagicMock()
        response.status_code = 200
        response.json.return_value = {"token": "test-token"}
        response.raise_for_status.return_value = None
        with patch("app.core.auth.requests.post", return_value=response) as post, patch(
            "app.core.auth.ca_bundle", return_value="/ca.pem"
        ):
            session = auth.login("producer@example.test", "secret")
        self.assertEqual(post.call_args.kwargs["verify"], "/ca.pem")
        self.assertEqual(session.token, "test-token")
        self.assertFalse(session.demo)

    def test_lookups_pass_verify(self) -> None:
        response = MagicMock()
        response.status_code = 200
        response.json.return_value = {"status": 200, "data": []}
        with patch("app.core.api.requests.get", return_value=response) as get, patch(
            "app.core.api.ca_bundle", return_value="/ca.pem"
        ):
            result = api.fetch_lookups(auth.Session(demo=False, token="t"))
        self.assertEqual(
            set(result), {"types", "channels", "categories", "languages", "casts"}
        )
        self.assertTrue(
            all(call.kwargs["verify"] == "/ca.pem" for call in get.call_args_list)
        )

    def test_ipfs_session_uses_bundle(self) -> None:
        # ipfs.py imports ca_bundle directly, so patch at its module.
        with patch("app.core.ipfs.ca_bundle", return_value="/ca.pem"):
            client = IpfsClient("http://127.0.0.1:5001", "https://gw.test/vp-ipfs")
        self.assertEqual(client.s.verify, "/ca.pem")


@unittest.skipUnless(
    os.environ.get("VP_LIVE_EMAIL") and os.environ.get("VP_LIVE_PASSWORD"),
    "set VP_LIVE_EMAIL and VP_LIVE_PASSWORD to run the live login check",
)
class LiveLoginTest(unittest.TestCase):
    """Optional end-to-end check against the configured Laravel server."""

    def test_live_login_and_lookups(self) -> None:
        email: str = os.environ["VP_LIVE_EMAIL"]
        password: str = os.environ["VP_LIVE_PASSWORD"]
        session = auth.login(email, password)
        self.assertFalse(session.demo)
        self.assertTrue(session.token)
        data = api.fetch_lookups(session)
        self.assertIn("types", data)


if __name__ == "__main__":
    unittest.main()
