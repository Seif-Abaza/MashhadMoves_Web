import time
from pathlib import Path

from PySide6.QtCore import Qt, QTimer
from PySide6.QtWidgets import (
    QFileDialog,
    QHBoxLayout,
    QLabel,
    QMainWindow,
    QMessageBox,
    QPlainTextEdit,
    QProgressBar,
    QSplitter,
    QStyle,
    QTabWidget,
    QToolButton,
    QVBoxLayout,
    QWidget,
)

from ..config import APP_NAME, DEMO_MAX_SECONDS, LADDER, SUBTITLE_FORMAT, WORK_ROOT
from ..core import api, auth
from ..core.pipeline import PartialUpload, upload_and_build, write_playlists
from ..core.playlist import build_master, prepare_playlist_files
from ..core.probe import ProbeError, probe
from ..core.project import Project, ProjectError
from ..core.subtitles import generate_subtitle
from ..core.transcode import Cancelled, TranscodeError, transcode
from ..workers import FuncWorker
from .info_panel import InfoPanel
from .login_dialog import LoginDialog
from .mode_panel import ModePanel, TrailerTab
from .player_widget import VlcPlayer
from .publish_form import PublishForm
from .upload_status import UploadStatus

AUTOSAVE_MS = 20_000


class MainWindow(QMainWindow):
    def __init__(self, session: auth.Session):
        super().__init__()
        self.session = session
        self.project: Project | None = None
        self.src: str | None = None
        self.info: dict | None = None
        self.result: dict | None = None
        self.playlists: dict | None = (
            None  # {"master", "meta", "variants": {name: path}} داخل المشروع
        )
        self.trailer_src: str | None = None  # مصدر فيديو التريلر
        self.trailer_info: dict | None = None  # بيانات التريلر الوصفية
        self.trailer_result: dict | None = None  # ناتج تحويل التريلر
        self.trailer_playlists: dict | None = None  # قوائم التريلر بعد الرفع
        self.worker: FuncWorker | None = None
        self._partial: PartialUpload | None = None
        self._upload_failed = False
        self._upload_title: str | None = None
        self._upload_exclude = frozenset()
        self.resize(1300, 860)
        self.setLayoutDirection(Qt.RightToLeft)

        self.player = VlcPlayer()
        self.mode_panel = ModePanel()
        self.panel = InfoPanel()
        self.upload_status = UploadStatus()
        self.form = PublishForm()
        self.trailer_tab = TrailerTab()

        self.form.generate_requested.connect(self.make_subtitle)
        self.form.refresh_requested.connect(self.load_lookups)
        self.trailer_tab.btn_convert.clicked.connect(self._request_trailer_convert)
        self.trailer_tab.source_selected.connect(self._trailer_source_selected)

        self.tabsmain = QTabWidget()
        self.tabsmain.addTab(self.player, "الفيلم")
        self.tabsmain.addTab(self.trailer_tab, "التريلر")

        self.tabs = QTabWidget()
        self.tabs.addTab(self.panel, "بيانات الفيديو")
        self.tabs.addTab(self.upload_status, "حالة الرفع")
        self.tabs.addTab(self.form, "بيانات النشر")

        self.bar = QProgressBar()
        self.bar.setFormat("%p% — جاهز")
        self.logbox = QPlainTextEdit(readOnly=True)
        self.logbox.setMaximumBlockCount(5000)
        self.mode = QLabel()

        st = self.style()
        self.b_new = self._btn(
            "مشروع جديد", st.standardIcon(QStyle.SP_FileIcon), self._toggle_new_save
        )
        self.b_openp = self._btn(
            "فتح مشروع", st.standardIcon(QStyle.SP_DialogOpenButton), self.open_project
        )
        self.b_open = self._btn(
            "فتح فيديو", st.standardIcon(QStyle.SP_DirOpenIcon), self.open_file
        )
        self.b_proc = self._btn(
            "تحويل ورفع", st.standardIcon(QStyle.SP_BrowserReload), self.process
        )
        self.b_retry = self._btn(
            "إعادة محاولة الفاشل", st.standardIcon(QStyle.SP_BrowserStop), self.upload
        )
        self.b_pub = self._btn(
            "نشر للخادم", st.standardIcon(QStyle.SP_DialogApplyButton), self.publish
        )
        self.b_login = self._btn(
            "تسجيل الدخول", st.standardIcon(QStyle.SP_DialogYesButton), self.do_login
        )
        self.b_cancel = self._btn(
            "إلغاء", st.standardIcon(QStyle.SP_DialogCancelButton), self.cancel
        )

        tools = QHBoxLayout()
        for b in (
            self.b_new,
            self.b_openp,
            self.b_open,
            self.b_proc,
            self.b_retry,
            self.b_pub,
            self.b_login,
            self.b_cancel,
        ):
            tools.addWidget(b)
        tools.addStretch(1)
        tools.addWidget(self.mode)

        left = QWidget()
        ll = QVBoxLayout(left)
        ll.setContentsMargins(0, 0, 0, 0)
        ll.addWidget(self.tabsmain, 1)
        ll.addWidget(self.mode_panel)
        split = QSplitter()
        split.addWidget(left)
        split.addWidget(self.tabs)
        split.setSizes([560, 680])

        root = QWidget()
        lay = QVBoxLayout(root)
        lay.addLayout(tools)
        lay.addWidget(split, 1)
        lay.addWidget(self.bar)
        lay.addWidget(self.logbox, 0)
        self.logbox.setFixedHeight(130)
        self.setCentralWidget(root)
        self.setWindowTitle(APP_NAME)

        self._autosave = QTimer(self)
        self._autosave.timeout.connect(self._save_project)
        self._autosave.start(AUTOSAVE_MS)

        self._refresh()
        self.log(
            "بدء التشغيل بوضع Demo — سجّل الدخول لتفعيل الرفع والنشر."
            if session.demo
            else f"مرحباً {session.email}"
        )
        self.log(
            "ابدأ بـ «مشروع جديد» لاختيار مكان الحفظ، أو «فتح مشروع»، أو افتح فيديو مباشرة."
        )
        if not session.demo:
            QTimer.singleShot(0, self.load_lookups)

    # ---------- مساعدات ----------
    def _btn(self, text, icon, slot) -> QToolButton:
        b = QToolButton()
        b.setText(text)
        b.setIcon(icon)
        b.setIconSize(b.iconSize() * 1.6)
        b.setToolButtonStyle(Qt.ToolButtonTextUnderIcon)
        b.setMinimumWidth(96)
        b.clicked.connect(
            lambda _checked=False, s=slot: s()
        )  # لا نمرّر قيمة checked للدالة
        return b

    def log(self, msg: str) -> None:
        self.logbox.appendPlainText(f"[{time.strftime('%H:%M:%S')}] {msg}")

    def _busy(self) -> bool:
        return self.worker is not None and self.worker.isRunning()

    def _limit(self) -> float | None:
        return float(DEMO_MAX_SECONDS) if self.session.demo else None

    def _refresh(self) -> None:
        st = self.style()
        busy = self._busy()
        full = not self.session.demo
        self.mode.setText(
            "<b style='color:#e67e22'>وضع Demo</b>"
            if self.session.demo
            else f"<b style='color:#27ae60'>{self.session.email}</b>"
        )
        self.b_new.setEnabled(not busy)
        self.b_new.setText("حفظ مشروع" if self.project else "مشروع جديد")
        self.b_new.setIcon(
            st.standardIcon(
                QStyle.SP_DialogSaveButton if self.project else QStyle.SP_FileIcon
            )
        )
        self.b_openp.setEnabled(not busy)
        self.b_open.setEnabled(not busy)
        self.b_proc.setEnabled(not busy and self.info is not None)
        self.b_retry.setEnabled(
            not busy and full and self.result is not None and self._upload_failed
        )
        self.b_pub.setEnabled(not busy and full)
        self.b_login.setVisible(self.session.demo)
        self.b_cancel.setEnabled(busy)
        self.mode_panel.setEnabled(not busy)
        self.form.setEnabled(full)
        self.form.btn_refresh.setEnabled(not busy)
        self.form.set_generate_enabled(not busy and self.src is not None)
        if not full:
            self.form.status.setText("سجّل الدخول لتفعيل نموذج النشر.")
        self.b_proc.setToolTip(
            ""
            if full
            else f"وضع Demo: تحويل أول {DEMO_MAX_SECONDS} ثوانٍ فقط، بدون رفع"
        )
        for b, tip in ((self.b_pub, "النشر"), (self.b_retry, "الرفع")):
            b.setToolTip("" if full else f"{tip} غير متاح في وضع Demo — سجّل الدخول")
        self.setWindowTitle(
            f"{APP_NAME} — {self.project.root}" if self.project else APP_NAME
        )

    def _run(self, fn, *args, on_done=None, then=None) -> None:
        ok = {"v": False}
        w = FuncWorker(fn, *args, parent=self)
        w.progress.connect(
            lambda p, m: (self.bar.setValue(p), self.bar.setFormat(f"%p% — {m}"))
        )
        w.log.connect(self.log)
        w.status.connect(self.upload_status.update_table)

        def done(r):
            ok["v"] = True
            if on_done:
                on_done(r)
            self._refresh()

        def finished():
            self._refresh()
            if ok["v"] and then:
                QTimer.singleShot(
                    0, then
                )  # الخطوة التالية بعد أن يُصبح العامل منتهياً فعلاً

        w.done.connect(done)
        w.failed.connect(self._failed)
        w.finished.connect(finished)
        self.worker = w
        self.bar.setValue(0)
        w.start()
        self._refresh()

    def _failed(self, text: str) -> None:
        self.log(f"✗ {text}")
        self.bar.setFormat("%p% — فشلت العملية")
        QMessageBox.warning(self, APP_NAME, text)
        p, self._partial = self._partial, None
        if p:
            self._upload_failed = True
            self._save_project()
            # لا يُنتَج master ناقص إلا بتأكيد صريح
            if (
                p.ok_rungs
                and QMessageBox.question(
                    self,
                    APP_NAME,
                    f"نجحت الجودات: {', '.join(p.ok_rungs)}\nوفشلت: {', '.join(p.failed_rungs)}\n\n"
                    "هل تريد المتابعة بالجودات الناجحة فقط وإنشاء master بدون الفاشلة؟",
                )
                == QMessageBox.Yes
            ):
                excl = frozenset(p.failed_rungs)
                QTimer.singleShot(300, lambda: self.upload(excl))
        self._refresh()

    def cancel(self) -> None:
        if self.worker:
            self.worker.cancel()
            self.log("طلب إلغاء...")

    # ---------- المشاريع ----------
    def _title_or_default(self) -> str:
        return self.form.title() or (Path(self.src).stem if self.src else "video")

    def _reset_state(self) -> None:
        self.player.stop()
        self.src = self.info = self.result = self.playlists = None
        self.trailer_src = self.trailer_info = self.trailer_result = (
            self.trailer_playlists
        ) = None
        self._upload_failed, self._partial = False, None
        self.upload_status.reset()
        self.panel.clear()
        self.mode_panel.clear()
        self.form.reset()
        self.trailer_tab.clear()
        self.bar.setValue(0)
        self.bar.setFormat("%p% — جاهز")

    def _auto_project(self, stem: str) -> None:
        safe = (
            "".join(c if c.isalnum() or c in "-_" else "_" for c in stem)[:40]
            or "video"
        )
        root = WORK_ROOT / "projects" / f"{safe}_{time.strftime('%Y%m%d_%H%M%S')}"
        self.project = Project.create(root)
        self.log(
            f"أُنشئ مشروع تلقائي في: {root} (لاختيار مكان آخر استخدم «مشروع جديد»)"
        )

    def _state(self) -> dict:
        proj = self.project
        pl = None
        if self.playlists:
            pl = {
                "master": proj.rel(self.playlists["master"]),
                "meta": proj.rel(self.playlists["meta"]),
                "variants": {
                    k: proj.rel(v) for k, v in self.playlists["variants"].items()
                },
            }
        res = None
        if self.result:
            res = {**self.result, "out_dir": proj.rel(self.result["out_dir"])}
        return {
            "title": self.form.title(),
            "source": proj.rel(self.src) if self.src else None,
            "trailer_source": proj.rel(self.trailer_src) if self.trailer_src else None,
            "mode": self.mode_panel.get_state(),
            "result": res,
            "playlists": pl,
            "upload_failed": self._upload_failed,
            "form": self.form.get_state(rel=lambda p, sub: proj.localize(p, sub)),
        }

    def _save_project(self) -> None:
        if not self.project:
            return
        try:
            self.project.save(self._state())
        except (OSError, ProjectError, ValueError) as e:
            self.log(f"تعذّر حفظ المشروع: {e}")

    def _toggle_new_save(self) -> None:
        if self.project:
            self._save_project()
        else:
            self.new_project()

    def new_project(self) -> None:
        if self._busy():
            return
        folder = QFileDialog.getExistingDirectory(
            self, "اختر المكان الذي سيُحفظ فيه المشروع الجديد"
        )
        if not folder:
            return
        root = Path(folder)
        if Project.is_project(root):
            QMessageBox.information(
                self, APP_NAME, "هذا المجلد مشروع محفوظ بالفعل — استخدم «فتح مشروع»."
            )
            return
        if any(root.iterdir()):
            root = root / f"vp_project_{time.strftime('%Y%m%d_%H%M%S')}"
            self.log(f"المجلد غير فارغ — سيُنشأ المشروع داخل: {root}")
        self._save_project()  # المشروع الحالي محفوظ قبل الانتقال
        try:
            proj = Project.create(root)
        except (ProjectError, OSError) as e:
            self._failed(str(e))
            return
        self._reset_state()
        self.project = proj
        self.log(f"✓ مشروع جديد: {proj.root}")
        self._refresh()

    def open_project(self) -> None:
        if self._busy():
            return
        folder = QFileDialog.getExistingDirectory(self, "اختر مجلد المشروع المحفوظ")
        if not folder:
            return
        try:
            proj, state = Project.open(Path(folder))
        except ProjectError as e:
            self._failed(str(e))
            return
        self._save_project()
        self._apply_project(proj, state)

    def _apply_project(self, proj: Project, st: dict) -> None:
        self._reset_state()
        self.project = proj
        src = proj.abs(st["source"]) if st.get("source") else None
        if src and Path(src).is_file():
            try:
                self._load_source(src, restore_mode=st.get("mode"), save=False)
            except ProbeError as e:
                self.log(f"✗ تعذّر قراءة فيديو المشروع: {e}")
        elif src:
            self.log(f"⚠ فيديو المشروع مفقود: {src}")
        res = st.get("result")
        if res and self.info:
            out = Path(proj.abs(res["out_dir"]))
            if all(
                (out / r["dir"] / "index.m3u8").is_file()
                for r in res.get("renditions", [])
            ):
                self.result = {**res, "out_dir": str(out)}
            else:
                self.log("⚠ ناتج التحويل غير مكتمل في المشروع — أعد «تحويل ورفع».")
        pl = st.get("playlists")
        if pl:
            files = {
                "master": proj.abs(pl["master"]),
                "meta": proj.abs(pl["meta"]),
                "variants": {
                    k: proj.abs(v) for k, v in (pl.get("variants") or {}).items()
                },
            }
            if Path(files["master"]).is_file():
                self.playlists = files
        self._upload_failed = bool(st.get("upload_failed")) and self.result is not None
        self.form.set_state(st.get("form") or {}, proj.abs)
        if self.info and not self.form.title():
            self.form.set_title(Path(self.src).stem)
        ts = st.get("trailer_source")
        if ts:
            tsrc = proj.abs(ts)
            if Path(tsrc).is_file():
                self.trailer_src = tsrc
                try:
                    self.trailer_info = probe(tsrc)
                    self.trailer_tab.set_source(tsrc, self.trailer_info)
                except ProbeError:
                    self.trailer_src = None
        self.log(f"✓ تم فتح المشروع: {proj.root}")
        self._refresh()

    # ---------- الدخول والقوائم ----------
    def do_login(self) -> None:
        dlg = LoginDialog(self)
        if dlg.exec() == LoginDialog.Accepted:
            self.session = dlg.session
            self.log(f"تم تسجيل الدخول: {self.session.email}")
            if self.info:
                keep = self.mode_panel.get_state()
                self.mode_panel.set_source(self.info, self._limit())
                self.mode_panel.apply_state(keep)
            self._refresh()
            self.load_lookups()
        self._refresh()

    def load_lookups(self) -> None:
        if self.session.demo or self._busy():
            return
        self.log("تحميل قوائم التصنيف واللغة والممثلين من الخادم...")
        self._run(
            lambda w: api.fetch_lookups(self.session), on_done=self.form.set_lookups
        )

    # ---------- الفيديو ----------
    def open_file(self) -> None:
        if self._busy():
            return
        path, _ = QFileDialog.getOpenFileName(
            self, "اختر فيديو", "", "MP4 (*.mp4);;كل الملفات (*)"
        )
        if path:
            self.open_video(path)

    def open_video(self, path: str) -> None:
        try:
            probe(path)  # فحص مبكر قبل نسخ ملف كبير
        except ProbeError as e:
            self._failed(str(e))
            return
        if self.project is None:
            try:
                self._auto_project(Path(path).stem)
            except (ProjectError, OSError) as e:
                self._failed(str(e))
                return
        elif self._inside_project(path):
            self._load_source(path)  # ملف من داخل المشروع نفسه: لا نسخ ولا حذف
            return
        elif self.src:
            if (
                QMessageBox.question(
                    self,
                    APP_NAME,
                    "المشروع الحالي يحتوي فيديو. استبداله سيحذف ناتج "
                    "التحويل والقوائم المرتبطة به. متابعة؟",
                )
                != QMessageBox.Yes
            ):
                return
            keep = self.form.get_state()
            self._reset_state()  # يوقف المشغّل أولاً (قبل حذف الملف)
            self.project.clear_processing()
            self.form.set_state(
                {
                    k: keep[k]
                    for k in (
                        "name",
                        "type_id",
                        "channel_id",
                        "category_id",
                        "language_id",
                        "cast_id",
                        "description",
                    )
                }
            )
        proj = self.project

        def job(w):
            return str(
                proj.copy_source(Path(path), w.progress.emit, lambda: w.cancelled)
            )

        self._run(job, on_done=lambda p: self._load_source(p))

    def _inside_project(self, path: str) -> bool:
        try:
            Path(path).resolve().relative_to(self.project.root)
            return True
        except ValueError:
            return False

    def _load_source(
        self, path: str, restore_mode: dict | None = None, save: bool = True
    ) -> None:
        info = probe(path)
        self.info, self.src = info, path
        self.result = self.playlists = None
        self._upload_failed = False
        self.upload_status.reset()
        self.panel.show_info(info)
        self.mode_panel.set_source(info, self._limit())
        if restore_mode:
            self.mode_panel.apply_state(restore_mode)
        self.player.load(path)
        if not self.form.title():
            self.form.set_title(Path(path).stem)
        if not restore_mode:
            self.form.set_duration(info["duration"])
            self.form.set_video_playlists(None)
        self.log(f"تم تحميل: {path}")
        if save:
            self._save_project()
        self._refresh()

    def _trailer_source_selected(self, path: str, info: dict) -> None:
        self.trailer_src = path
        self.trailer_info = info
        self._save_project()
        self.log(f"تم اختيار التريلر: {path}")

    def _request_trailer_convert(self) -> None:
        if self._busy() or not self.trailer_src:
            return
        self._transcode_trailer()

    # ---------- تحويل + رفع (خطوة واحدة) ----------
    def process(self) -> None:
        if self._busy() or not (self.src and self.info and self.project):
            return
        try:
            mode, rungs = self.mode_panel.selection()
        except ValueError as e:
            self._failed(str(e))
            return
        limit, full = self._limit(), not self.session.demo
        if not full:
            self.log(f"وضع Demo: تحويل أول {DEMO_MAX_SECONDS} ثوانٍ فقط، بدون رفع.")
        self._save_project()
        out_dir, src, info = self.project.hls_dir, self.src, self.info

        def job(w):
            try:
                return transcode(
                    src,
                    info,
                    out_dir,
                    rungs,
                    limit,
                    mode,
                    w.progress.emit,
                    w.log.emit,
                    lambda: w.cancelled,
                )
            except Cancelled:
                raise InterruptedError("أُلغي التحويل")
            except TranscodeError as e:
                raise RuntimeError(str(e))

        self._run(job, on_done=self._converted)

    def _converted(self, result: dict) -> None:
        self.result, self.playlists = result, None
        self._upload_failed = False
        self.upload_status.reset()
        self.form.set_duration(result["duration"])
        self.form.set_video_playlists(None)
        self.log(f"اكتمل التحويل: {', '.join(r['name'] for r in result['renditions'])}")
        self._save_project()
        if self.trailer_src:
            self._transcode_trailer()
        elif not self.session.demo:
            self.upload()

    def _trailer_rungs(self, info: dict) -> list[tuple[int, int]]:
        short = min(info["width"], info["height"])
        rungs = [(p, b) for p, b in LADDER if p <= short]
        rungs = [r for r in rungs if r[0] <= 720] or rungs
        if not rungs:
            p = max(2, short - short % 2)
            rungs = [(p, max(200, int(800 * p / 360)))]
        return [rungs[0]]  # جودة واحدة سريعة للتريلر

    def _transcode_trailer(self) -> None:
        if not self.project or not self.trailer_src:
            return
        info = self.trailer_info or probe(self.trailer_src)
        self.trailer_info = info
        out_dir = self.project.hls_dir / "trailer"

        def job(w):
            try:
                return transcode(
                    self.trailer_src,
                    info,
                    out_dir,
                    self._trailer_rungs(info),
                    None,
                    "single",
                    w.progress.emit,
                    w.log.emit,
                    lambda: w.cancelled,
                )
            except Cancelled:
                raise InterruptedError("أُلغي تحويل التريلر")
            except TranscodeError as e:
                raise RuntimeError(str(e))

        self._run(job, on_done=self._converted_trailer)

    def _converted_trailer(self, result: dict) -> None:
        self.trailer_result = result
        self._write_trailer_local_m3u8(result)
        self._save_project()
        self.log("اكتمل تحويل التريلر")
        if not self.session.demo:
            self.upload()

    def _write_trailer_local_m3u8(self, result: dict) -> None:
        rend = result["renditions"][0]
        vdir = self.project.hls_dir / "trailer" / f"v{rend['height']}"
        text = build_master(
            [{**rend, "url": str(vdir / "index.m3u8")}],
            {
                "title": "trailer",
                "duration": result["duration"],
                "gateway": "local",
                "mode": "single",
            },
        )
        d = self.project.assets_dir / "trailer"
        d.mkdir(parents=True, exist_ok=True)
        p = d / "trailer_master.m3u8"
        p.write_text(text, encoding="utf-8")
        self.form.trailer_m3u8.set_path(str(p))

    def upload(self, exclude=frozenset()) -> None:
        if self._busy() or self.session.demo:
            return
        if not self.result and not self.trailer_result:
            return
        title = self._title_or_default()
        self.tabs.setCurrentWidget(self.upload_status)
        self._upload_title = title
        self._upload_exclude = exclude
        if self.result:
            self._do_upload(self.result, is_trailer=False)
        else:
            self._do_upload(self.trailer_result, is_trailer=True)

    def _do_upload(self, result: dict, is_trailer: bool) -> None:
        def job(w):
            try:
                return upload_and_build(
                    w,
                    result,
                    self._upload_title,
                    frozenset() if is_trailer else self._upload_exclude,
                )
            except PartialUpload as e:
                self._partial = e
                raise

        def done(built: dict) -> None:
            if is_trailer:
                self._uploaded_trailer(built)
            else:
                self._uploaded_main(built)

        self._run(job, on_done=done)

    def _uploaded_main(self, built: dict) -> None:
        self.playlists = write_playlists(
            Path(self.result["out_dir"]),
            self.project.playlists_dir,
            self._upload_title,
            built,
        )
        self._upload_failed = False
        self.form.set_video_playlists(
            {"master": self.playlists["master"], "variants": self.playlists["variants"]}
        )
        self.log(f"✓ تم تثبيت كل الأجزاء. CID الرئيسي: {built['master_cid']}")
        self.log(f"✓ حُفظت القوائم في المشروع: {self.project.playlists_dir}")
        self._save_project()
        if self.trailer_result:
            self._do_upload(self.trailer_result, is_trailer=True)

    def _uploaded_trailer(self, built: dict) -> None:
        d = self.project.assets_dir / "trailer"
        self.trailer_playlists = write_playlists(
            Path(self.trailer_result["out_dir"]), d, self._upload_title, built
        )
        self._upload_failed = False
        self.form.trailer_m3u8.set_path(self.trailer_playlists["master"])
        self.log(f"✓ تريلر مرفوع: {self.trailer_playlists['master']}")
        self._save_project()

    # ---------- الترجمة ----------
    def make_subtitle(self, row: int, code: str, name: str) -> None:
        if self._busy() or not (self.src and self.info and self.project):
            self.log("افتح الفيديو الأساسي أولاً (أو انتظر انتهاء العملية الجارية).")
            return
        out = self.project.subs_dir / f"{Path(self.src).stem}_{code}.{SUBTITLE_FORMAT}"
        src, dur = self.src, self.info["duration"]
        self.log(f"توليد ترجمة {name} من الفيديو الأساسي...")

        def job(w):
            return generate_subtitle(
                src,
                dur,
                code,
                out,
                SUBTITLE_FORMAT,
                w.progress.emit,
                w.log.emit,
                lambda: w.cancelled,
            )

        def done(p):
            self.form.set_subtitle_path(row, str(p))
            self._save_project()

        self._run(job, on_done=done)

    # ---------- النشر ----------
    def publish(self) -> None:
        self._save_project()
        if self._busy():
            return
        fields, files, errors = self.form.collect()
        if errors:
            self.tabs.setCurrentWidget(self.form)
            self.log("✗ بيانات ناقصة: " + " | ".join(errors))
            QMessageBox.warning(
                self, "بيانات النشر ناقصة", "\n".join("• " + x for x in errors)
            )
            return
        if self.playlists and Path(self.playlists["meta"]).is_file():
            files["vp_meta"] = self.playlists[
                "meta"
            ]  # بيانات وصفية + خريطة CID (اختياري على الخادم)
            files = prepare_playlist_files(files)
        self.log(f"إرسال «{fields['name']}» إلى الخادم...")

        def done(r):
            msg = (r or {}).get("success", "تم الإرسال")
            self.log(f"✓ {msg} — بانتظار موافقة المشرف")
            QMessageBox.information(
                self, APP_NAME, f"{msg}\nسيظهر المحتوى بعد موافقة المشرف."
            )

        self._run(
            lambda w: api.submit_content(self.session, fields, files), on_done=done
        )

    def closeEvent(self, e) -> None:
        self._autosave.stop()
        if self.worker and self.worker.isRunning():
            self.worker.cancel()
            self.worker.wait(5000)
        self._save_project()
        self.player.shutdown()
        super().closeEvent(e)
