"""Tests for the payload the studio sends to the Laravel producer API."""

from __future__ import annotations

import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from PIL import Image

from app.config import IMAGE_MAX_BYTES, ipfs_gateway_origin
from app.core.images import LANDSCAPE_TARGET, ImagePrepareError, prepare_upload_image
from app.core.playlist import (
    normalize_gateway_urls,
    normalize_metadata,
    prepare_playlist_files,
)


class GatewayUrlTest(unittest.TestCase):
    """m3u8 URIs and vp_meta use the gateway ORIGIN, not the client base path."""

    def test_origin_is_derived_from_configured_gateway(self) -> None:
        with patch(
            "app.config.ipfs_gateway_url", return_value="https://192.168.1.7/vp-ipfs/"
        ):
            self.assertEqual(ipfs_gateway_origin(), "https://192.168.1.7")

    def test_normalize_master_rewrites_uri_prefix(self) -> None:
        master = (
            "#EXTM3U\n"
            "https://192.168.1.7/vp-ipfs/ipfs/bafkreiabc\n"
            "#EXT-X-STREAM-INF:BANDWIDTH=1\n"
            "https://192.168.1.7/vp-ipfs/ipfs/bafkreidef\n"
        )
        out = normalize_gateway_urls(
            master, "https://192.168.1.7", "https://192.168.1.7/vp-ipfs"
        )
        self.assertNotIn("/vp-ipfs/ipfs/", out)
        self.assertEqual(out.count("https://192.168.1.7/ipfs/"), 2)
        self.assertIn("#EXT-X-STREAM-INF:BANDWIDTH=1", out)

    def test_normalize_metadata(self) -> None:
        meta = {
            "gateway": "https://192.168.1.7/vp-ipfs",
            "renditions": [
                {"name": "720p", "url": "https://192.168.1.7/vp-ipfs/ipfs/bafkreiabc"}
            ],
            "cid_map": {"a": "bafkreiabc"},
        }
        out = normalize_metadata(
            meta, "https://192.168.1.7", "https://192.168.1.7/vp-ipfs"
        )
        self.assertEqual(out["gateway"], "https://192.168.1.7")
        self.assertEqual(
            out["renditions"][0]["url"], "https://192.168.1.7/ipfs/bafkreiabc"
        )
        self.assertEqual(out["cid_map"], {"a": "bafkreiabc"})

    def test_prepare_playlist_files_writes_normalized_copies(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            master = root / "master.m3u8"
            meta = root / "meta.json"
            master.write_text(
                "#EXTM3U\nhttps://192.168.1.7/vp-ipfs/ipfs/bafkreiabc\n",
                encoding="utf-8",
            )
            meta.write_text(
                json.dumps(
                    {"gateway": "https://192.168.1.7/vp-ipfs", "renditions": []}
                ),
                encoding="utf-8",
            )
            files = {"video_320": str(master), "vp_meta": str(meta)}
            with patch(
                "app.core.playlist.ipfs_gateway_url",
                return_value="https://192.168.1.7/vp-ipfs",
            ), patch(
                "app.core.playlist.ipfs_gateway_origin",
                return_value="https://192.168.1.7",
            ):
                out = prepare_playlist_files(files)
            self.assertNotEqual(out["video_320"], str(master))
            self.assertNotIn(
                "/vp-ipfs/ipfs/", Path(out["video_320"]).read_text(encoding="utf-8")
            )
            self.assertEqual(
                json.loads(Path(out["vp_meta"]).read_text(encoding="utf-8"))["gateway"],
                "https://192.168.1.7",
            )


class ImageUploadTest(unittest.TestCase):
    """Large images are downscaled/compressed locally before upload."""

    def test_landscape_is_downscaled_and_compressed(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            src = Path(tmp) / "big-landscape.png"
            # Deterministic high-entropy image so the PNG exceeds the upload cap.
            Image.new("RGB", (3000, 1800)).save(src, format="PNG")
            out = prepare_upload_image(src, LANDSCAPE_TARGET)
            with Image.open(out) as im:
                self.assertLessEqual(im.width, LANDSCAPE_TARGET.width)
                self.assertLessEqual(im.height, LANDSCAPE_TARGET.height)
            self.assertLessEqual(out.stat().st_size, IMAGE_MAX_BYTES)
            self.assertEqual(out.suffix, ".jpg")

    def test_missing_image_raises(self) -> None:
        with self.assertRaises(ImagePrepareError):
            prepare_upload_image(Path("/does/not/exist.png"), LANDSCAPE_TARGET)


if __name__ == "__main__":
    unittest.main()
