"""اختبار تكاملي للنافذة (بدون شاشة): مشروع جديد ← فيديو ← تحويل ورفع ← حفظ ← فتح (حتى بعد نقل المجلد)."""

import os
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
from pathlib import Path

os.environ["QT_QPA_PLATFORM"] = "offscreen"
os.environ["VP_IPFS_GATEWAY_URL"] = "https://gw.test"
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

try:
    from PySide6.QtWidgets import QApplication, QFileDialog, QMessageBox

    HAVE_QT = True
except ImportError:
    HAVE_QT = False
HAVE_FFMPEG = shutil.which("ffmpeg") is not None


@unittest.skipUnless(HAVE_QT and HAVE_FFMPEG, "PySide6/ffmpeg غير متاحين")
class WindowFlowTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        from PySide6.QtCore import Qt

        from app.core import pipeline
        from app.core.auth import Session
        from app.ui import main_window as mw
        from tests.test_core import FakeClient

        cls.Qt, cls.pipeline, cls.Session, cls.mw, cls.Fake = (
            Qt,
            pipeline,
            Session,
            mw,
            FakeClient,
        )
        cls.app = QApplication.instance() or QApplication([])
        cls.tmp = Path(tempfile.mkdtemp())
        cls.src = cls.tmp / "movie.mp4"
        subprocess.run(
            [
                "ffmpeg",
                "-hide_banner",
                "-loglevel",
                "error",
                "-y",
                "-f",
                "lavfi",
                "-i",
                "testsrc2=size=1280x720:rate=30:duration=6",
                "-f",
                "lavfi",
                "-i",
                "sine=duration=6",
                "-c:v",
                "libx264",
                "-pix_fmt",
                "yuv420p",
                "-c:a",
                "aac",
                "-shortest",
                str(cls.src),
            ],
            check=True,
        )
        cls.small = cls.tmp / "small.mp4"
        subprocess.run(
            [
                "ffmpeg",
                "-hide_banner",
                "-loglevel",
                "error",
                "-y",
                "-f",
                "lavfi",
                "-i",
                "testsrc2=size=640x360:rate=30:duration=4",
                "-c:v",
                "libx264",
                "-pix_fmt",
                "yuv420p",
                str(cls.small),
            ],
            check=True,
        )
        cls.thumb = cls.tmp / "ext" / "thumb.png"
        cls.thumb.parent.mkdir()
        subprocess.run(
            [
                "ffmpeg",
                "-hide_banner",
                "-loglevel",
                "error",
                "-y",
                "-f",
                "lavfi",
                "-i",
                "color=c=red:s=300x450",
                "-frames:v",
                "1",
                str(cls.thumb),
            ],
            check=True,
        )
        cls.land = cls.tmp / "ext" / "land.jpg"
        subprocess.run(
            [
                "ffmpeg",
                "-hide_banner",
                "-loglevel",
                "error",
                "-y",
                "-f",
                "lavfi",
                "-i",
                "color=c=blue:s=450x300",
                "-frames:v",
                "1",
                str(cls.land),
            ],
            check=True,
        )
        cls.trailer = cls.tmp / "ext" / "trailer.m3u8"
        cls.trailer.write_text("#EXTM3U\n")
        cls.srt = cls.tmp / "ext" / "a.srt"
        cls.srt.write_text("1\n00:00:00,000 --> 00:00:01,000\nhi\n", encoding="utf-8")
        cls.look = {
            "types": [{"id": 1, "name": "Movies", "type": 1}],
            "channels": [],
            "categories": [{"id": 1, "name": "A"}, {"id": 2, "name": "B"}],
            "languages": [{"id": 3, "name": "Ar"}],
            "casts": [{"id": 5, "name": "X"}, {"id": 6, "name": "Y"}],
        }

        # لا نوافذ حوار ولا شبكة
        cls.dialogs, cls.next_dir, cls.answer = [], None, QMessageBox.Yes
        QMessageBox.warning = staticmethod(
            lambda *a, **k: cls.dialogs.append(("warn", a[2:]))
        )
        QMessageBox.information = staticmethod(
            lambda *a, **k: cls.dialogs.append(("info", a[2:]))
        )
        QMessageBox.question = staticmethod(lambda *a, **k: cls.answer)
        QFileDialog.getExistingDirectory = staticmethod(
            lambda *a, **k: str(cls.next_dir)
        )
        mw.MainWindow.load_lookups = lambda self: None
        cls._orig_client = pipeline.IpfsClient
        pipeline.IpfsClient = FakeClient
        mw.WORK_ROOT = cls.tmp / "work"

    @classmethod
    def tearDownClass(cls):
        cls.pipeline.IpfsClient = cls._orig_client
        shutil.rmtree(cls.tmp, ignore_errors=True)

    # ---- أدوات ----
    def wait(self, cond, timeout=180):
        t = time.time()
        while time.time() - t < timeout:
            self.app.processEvents()
            if cond():
                return
            time.sleep(0.02)
        self.fail(
            "انتهت المهلة. السجل:\n" + "\n".join(str(d) for d in self.dialogs[-3:])
        )

    def window(self, demo=False):
        s = (
            self.Session(demo=True)
            if demo
            else self.Session(demo=False, email="p@x.com", token="t")
        )
        w = self.mw.MainWindow(s)
        w.player.shutdown = lambda: None
        self.addCleanup(w.close)
        return w

    def new_project(self, w, name):
        type(self).next_dir = self.tmp / name
        (self.tmp / name).mkdir(exist_ok=True)
        w.new_project()
        self.assertIsNotNone(w.project)

    def fill(self, w):
        f = w.form
        f.set_lookups(self.look)
        f.set_title("فيلم تجريبي")
        f.type.setCurrentIndex(1)
        for p in (f.cat, f.lang, f.cast):
            p.list.item(0).setCheckState(self.Qt.Checked)
        f.cast.list.item(1).setCheckState(self.Qt.Checked)
        for c in (f.premium, f.is_title, f.download, f.comment, f.like):
            c.setCurrentIndex(2)
        f.rent.setCurrentIndex(2)
        f.desc.setPlainText("وصف")
        f.thumb.set_path(str(self.thumb))
        f.land.set_path(str(self.land))
        f.trailer_m3u8.set_path(str(self.trailer))
        f.sub_rows[0].combo.setCurrentIndex(1)
        f.sub_rows[0].file.set_path(str(self.srt))

    # ---- الاختبارات ----
    def test_full_flow_save_move_reopen(self):
        self.Fake.uploads, self.Fake.fail_names = [], set()
        w = self.window()
        # أزرار: لا «فيديو تجريبي» ولا «حفظ m3u8»، وخطوة واحدة للتحويل والرفع
        texts = {b.text() for b in w.findChildren(type(w.b_new))}
        self.assertNotIn("فيديو تجريبي", texts)
        self.assertNotIn("حفظ m3u8", texts)
        self.assertNotIn("رفع وتثبيت IPFS", texts)
        self.assertTrue({"مشروع جديد", "فتح مشروع", "تحويل ورفع"} <= texts)

        self.new_project(w, "proj1")
        w.open_video(str(self.src))
        self.wait(lambda: w.info is not None)
        proj = w.project
        self.assertTrue((proj.source_dir / "movie.mp4").is_file())
        self.assertIn("720p", w.mode_panel.preview.text())

        w.process()  # تحويل ثم رفع تلقائياً (خطوة واحدة)
        self.wait(lambda: w.playlists is not None)
        self.assertTrue(self.Fake.uploads, "الرفع حدث بعد التحويل دون ضغط زر ثانٍ")
        self.assertEqual(sorted(w.playlists["variants"]), ["360p", "480p", "720p"])
        for p in [w.playlists["master"], *w.playlists["variants"].values()]:
            self.assertTrue(Path(p).is_file() and proj.root in Path(p).parents)

        # الخادم يتطلب Master دائماً: قائمة جودة واحدة تُرفض (rendition count)
        cb = w.form.video_m3u8
        keys = [cb.itemData(i)["key"] for i in range(cb.count())]
        self.assertEqual(keys, ["master"])
        self.assertFalse(cb.isEnabled())
        self.assertEqual(cb.currentData()["key"], "master")
        self.assertEqual(w.form.video_playlist_path(), w.playlists["master"])

        self.fill(w)
        _, files, errs = w.form.collect()
        self.assertEqual(errs, [])
        self.assertEqual(files["video_320"], w.playlists["master"])
        w._save_project()

        import json

        st = json.loads((proj.root / "project.json").read_text(encoding="utf-8"))
        blob = json.dumps(st)
        self.assertNotIn(str(self.tmp), blob, "كل المسارات نسبية")
        self.assertEqual(st["form"]["thumbnail"], "assets/thumbnail/thumb.png")
        self.assertTrue((proj.root / "assets/thumbnail/thumb.png").is_file())
        self.assertTrue((proj.root / "assets/subtitles/a.srt").is_file())
        w.close()

        # نقل المجلد كاملاً ثم فتحه في نافذة جديدة
        moved = self.tmp / "moved_proj"
        shutil.move(str(proj.root), str(moved))
        w2 = self.window()
        type(self).next_dir = moved
        w2.open_project()
        self.assertEqual(Path(w2.src), moved / "source" / "movie.mp4")
        self.assertIsNotNone(w2.info)
        self.assertEqual(
            [r["name"] for r in w2.result["renditions"]], ["720p", "480p", "360p"]
        )
        self.assertEqual(Path(w2.result["out_dir"]), moved / "hls")
        self.assertEqual(sorted(w2.playlists["variants"]), ["360p", "480p", "720p"])
        self.assertEqual(w2.form.title(), "فيلم تجريبي")
        self.assertEqual(w2.form.desc.toPlainText(), "وصف")
        self.assertEqual(
            w2.form.video_m3u8.currentData()["key"], "master"
        )  # Master إلزامي
        self.assertEqual(
            Path(w2.form.thumb.path()), moved / "assets/thumbnail/thumb.png"
        )
        self.assertEqual(w2.form.sub_rows[0].combo.currentData(), ("Arabic", "ar"))
        self.assertEqual(
            Path(w2.form.sub_rows[0].file.path()), moved / "assets/subtitles/a.srt"
        )
        self.assertEqual(
            Path(w2.form.trailer_m3u8.path()), moved / "assets/trailer/trailer.m3u8"
        )
        self.assertEqual(w2.mode_panel.mode(), "auto")
        self.assertEqual(w2.form.premium.value(), 0)
        self.assertEqual(w2.form.rent.value(), 0)
        # قوائم الخادم تصل بعد الفتح: الاختيارات المعلّقة تُطبَّق
        w2.form.set_lookups(self.look)
        self.assertEqual(w2.form.cast.selected(), [5, 6])
        self.assertEqual(w2.form.cat.selected(), [1])
        self.assertEqual(w2.form.type.currentData()["id"], 1)
        _, files, errs = w2.form.collect()
        self.assertEqual(errs, [])
        self.assertEqual(
            Path(files["video_320"]),
            moved / "playlists" / Path(w2.playlists["master"]).name,
        )
        # تحديث القوائم لا يمسح الاختيار
        w2.form.set_lookups(self.look)
        self.assertEqual(w2.form.cast.selected(), [5, 6])

        # إعادة المعالجة في المشروع المنقول تتخطى المكتمل ولا تعيد رفع المثبّت
        self.Fake.uploads = []
        w2.process()
        self.wait(lambda: w2.playlists is not None and not w2._busy())
        self.assertFalse(
            [u for u in self.Fake.uploads if u.endswith((".m4s", "init.mp4"))]
        )

    def test_single_quality_is_automatic(self):
        self.Fake.uploads, self.Fake.fail_names = [], set()
        w = self.window()
        self.new_project(w, "proj2")
        w.open_video(str(self.src))
        self.wait(lambda: w.info is not None)
        w.mode_panel.r_single.setChecked(True)
        w.process()
        self.wait(lambda: w.playlists is not None)
        cb = w.form.video_m3u8
        self.assertEqual(cb.count(), 1)
        self.assertFalse(cb.isEnabled())
        self.assertTrue(w.form.video_playlist_path().endswith("_master.m3u8"))
        self.assertEqual(list(w.playlists["variants"]), ["720p"])

    def test_default_when_720_missing(self):
        w = self.window()
        w.form.set_video_playlists(
            {"master": "m", "variants": {"480p": "a", "360p": "b"}}
        )
        self.assertEqual(
            w.form.video_m3u8.currentData()["key"], "master"
        )  # Master إلزامي
        self.assertEqual(w.form.video_playlist_path(), "m")
        w.form.set_video_playlists(
            {"master": "m", "variants": {"1080p": "a", "360p": "b"}}
        )
        self.assertEqual(w.form.video_m3u8.currentData()["key"], "master")
        w.form.set_video_playlists({"master": "m", "variants": {"1080p": "a"}})
        self.assertFalse(w.form.video_m3u8.isEnabled())

    def test_demo_converts_only(self):
        self.Fake.uploads = []
        w = self.window(demo=True)
        w.open_video(str(self.src))  # بلا مشروع: يُنشأ تلقائياً
        self.wait(lambda: w.info is not None)
        self.assertTrue(
            str(w.project.root).startswith(str(self.tmp / "work" / "projects"))
        )
        w.process()
        self.wait(lambda: w.result is not None and not w._busy())
        self.assertIsNone(w.playlists)
        self.assertEqual(self.Fake.uploads, [], "Demo لا يرفع")
        self.assertLessEqual(w.result["duration"], 10.0)

    def test_main_and_trailer_m3u8_both_uploaded(self):
        """Both the film and the trailer must be pinned in one process() call."""
        from app.core.probe import probe

        self.Fake.uploads, self.Fake.fail_names = [], set()
        w = self.window()
        self.new_project(w, "proj_both")
        w.open_video(str(self.src))
        self.wait(lambda: w.info is not None)

        trailer_info = probe(str(self.small))
        w.trailer_src = str(self.small)
        w.trailer_info = trailer_info
        w.trailer_tab.set_source(str(self.small), trailer_info)

        w.process()
        self.wait(
            lambda: (
                w.playlists is not None
                and w.trailer_playlists is not None
                and not w._busy()
            )
        )
        uploads = list(self.Fake.uploads)
        self.assertTrue(
            any(u.startswith("trailer/") for u in uploads),
            f"trailer m3u8 segments were not uploaded: {uploads}",
        )
        self.assertTrue(
            any(not u.startswith("trailer/") for u in uploads),
            f"main m3u8 segments were not uploaded: {uploads}",
        )
        self.assertTrue(w._trailer_uploaded)

    def test_trailer_upload_continues_after_main_upload_failure(self):
        w = self.window()
        w.trailer_result = {"out_dir": "unused"}
        called: list[bool] = []
        w._start_trailer_upload = lambda: called.append(True)  # type: ignore[method-assign]
        w._upload_target = "main"
        w._failed("_main upload failed_")
        self.wait(lambda: bool(called))
        self.assertTrue(called, "trailer upload must be attempted even if main upload fails")

    def test_bad_project_folder_and_nonempty_new(self):
        w = self.window()
        type(self).next_dir = self.tmp / "ext"  # مجلد عادي (ليس مشروعاً)
        w.open_project()
        self.assertIsNone(w.project)
        self.assertTrue(self.dialogs and self.dialogs[-1][0] == "warn")
        w.new_project()  # مجلد غير فارغ: ينشئ مجلداً فرعياً
        self.assertEqual(w.project.root.parent, (self.tmp / "ext").resolve())
        self.assertTrue(w.project.root.name.startswith("vp_project_"))


if __name__ == "__main__":
    unittest.main()
