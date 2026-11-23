"""The API must always receive the master playlist, never a single rendition."""

from __future__ import annotations

import os
import sys
import tempfile
import unittest
from pathlib import Path

os.environ["QT_QPA_PLATFORM"] = "offscreen"
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from PySide6.QtWidgets import QApplication

from app.config import REQUIRE_SUBTITLE
from app.ui.publish_form import PublishForm


class MasterPlaylistTest(unittest.TestCase):
    """Multi-rendition projects publish the master, which the server validates."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.app = QApplication.instance() or QApplication([])

    def test_multi_rendition_selection_uses_master_path(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            master = root / "master.m3u8"
            variants = {
                name: root / f"{name}.m3u8" for name in ("720p", "480p", "360p")
            }
            for path in (master, *variants.values()):
                path.write_text("#EXTM3U\n", encoding="utf-8")

            form = PublishForm()
            form.set_video_playlists(
                {
                    "master": str(master),
                    "variants": {name: str(path) for name, path in variants.items()},
                }
            )
            # The restored project chose a single rendition; publishing must ignore it.
            form.set_video_playlists(
                {
                    "master": str(master),
                    "variants": {name: str(path) for name, path in variants.items()},
                },
                choice="720p",
            )
            self.assertEqual(form.video_playlist_path(), str(master))

    def test_subtitles_are_optional(self) -> None:
        self.assertFalse(REQUIRE_SUBTITLE)


if __name__ == "__main__":
    unittest.main()
