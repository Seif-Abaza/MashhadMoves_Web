import html
import time
from dataclasses import asdict
from pathlib import Path

from PySide6.QtCore import Qt, QTimer, Signal
from PySide6.QtWidgets import (
    QApplication,
    QComboBox,
    QFileDialog,
    QFrame,
    QHBoxLayout,
    QLabel,
    QMainWindow,
    QMenu,
    QMessageBox,
    QPlainTextEdit,
    QProgressBar,
    QSplitter,
    QTabWidget,
    QToolButton,
    QVBoxLayout,
    QWidget,
)

from ..branding import icon, logo_pixmap
from ..config import APP_NAME, DEMO_MAX_SECONDS, LADDER, SUBTITLE_FORMAT, WORK_ROOT
from ..core import api, auth
from ..core.i18n import SUPPORTED, language
from ..core.pipeline import PartialUpload, upload_and_build, write_playlists
from ..core.playlist import build_master, prepare_playlist_files
from ..core.probe import ProbeError, probe
from ..core.project import Project, ProjectError
from ..core.session_store import SessionStore
from ..core.subtitles import generate_subtitle
from ..core.transcode import Cancelled, TranscodeError, transcode
from ..theme.theme_manager import ThemeManager
from ..workers import FuncWorker
from .components.badges import StatusBadge
from .components.buttons import tool_button
from .components.framework import toast
from .info_panel import InfoPanel
from .mode_panel import ModePanel, TrailerTab
from .player_widget import VlcPlayer
from .publish_form import PublishForm
from .upload_status import UploadStatus
from .video_fx_panel import VideoFxPanel

AUTOSAVE_MS = 20_000
VERSION = "1.0.0"


class MainWindow(QMainWindow):
    """Operational dashboard: original workflow with a cinematic UI shell."""

    logoutRequested = Signal()
    loginRequested = Signal()

    def __init__(
        self, session: auth.Session, theme_manager: ThemeManager | None = None
    ):
        super().__init__()
        self.session = session
        self.theme_manager = theme_manager
        self._session_store = SessionStore()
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
        self._upload_target = ""          # "main" | "trailer" — for failure routing
        self._trailer_upload_started = False
        self._trailer_uploaded = False
        self.resize(1440, 900)
        self.setMinimumSize(1120, 720)
        self.setLayoutDirection(Qt.LayoutDirection.RightToLeft)

        self.player = VlcPlayer()
        self.mode_panel = ModePanel()
        self.panel = InfoPanel()
        self.upload_status = UploadStatus(theme_manager)
        self.form = PublishForm()
        self.trailer_tab = TrailerTab()
        self.fx_panel = VideoFxPanel(self, log=self.log, runner=self._run)

        self.form.generate_requested.connect(self.make_subtitle)
        self.form.refresh_requested.connect(self.load_lookups)
        self.trailer_tab.source_selected.connect(self._trailer_source_selected)

        self.tabsmain = QTabWidget()
        self.tabsmain.addTab(self.player, "الفيلم")
        self.tabsmain.addTab(self.trailer_tab, "التريلر")

        self.tabs = QTabWidget()
        self.tabs.addTab(self.panel, "بيانات الفيديو")
        self.tabs.addTab(self.upload_status, "حالة الرفع")
        self.tabs.addTab(self.form, "بيانات النشر")
        self.tabs.addTab(self.fx_panel, "معالجة الفيديو")

        self.bar = QProgressBar()
        self.bar.setObjectName("overallProgress")
        self.bar.setFormat("%p% — جاهز")
        self.logbox = QPlainTextEdit(readOnly=True)
        self.logbox.setObjectName("consoleLog")
        self.logbox.setMaximumBlockCount(5000)
        self.mode = QLabel()

        # ---- branded header ----
        self.header = QFrame(self)
        header = self.header
        header.setObjectName("appHeader")
        hl = QHBoxLayout(header)
        hl.setContentsMargins(16, 8, 16, 8)
        hl.setSpacing(12)
        mark = QLabel(header)
        brand_mark = logo_pixmap(46, 46)
        if brand_mark is not None:
            mark.setPixmap(brand_mark)
        brand_box = QVBoxLayout()
        brand_box.setSpacing(0)
        self.brand_name = QLabel("MashhadMovies Studio", header)
        brand_name = self.brand_name
        brand_name.setObjectName("headerBrand")
        self.brand_tag = QLabel("Cinematic Production & Distribution", header)
        brand_tag = self.brand_tag
        brand_tag.setObjectName("headerTagline")
        brand_box.addWidget(brand_name)
        brand_box.addWidget(brand_tag)
        hl.addWidget(mark)
        hl.addLayout(brand_box)
        hl.addStretch(1)
        self.account = QLabel(header)
        self.account.setObjectName("headerAccount")
        self.connection = StatusBadge("وضع Demo", "warning", header)
        self.connection.setObjectName("headerStatus")
        self.version_label = QLabel(f"الإصدار {VERSION}", header)
        version = self.version_label
        version.setObjectName("headerVersion")
        hl.addWidget(self.account)
        hl.addWidget(self.connection)
        hl.addWidget(version)
        self.lang_label = QLabel("اللغة:", header)
        hl.addWidget(self.lang_label)
        self.lang_combo = QComboBox(header)
        self.lang_combo.setObjectName("languageCombo")
        for code, label in SUPPORTED.items():
            self.lang_combo.addItem(label, code)
        index = self.lang_combo.findData(language().current)
        if index >= 0:
            self.lang_combo.setCurrentIndex(index)
        self.lang_combo.activated.connect(self._choose_language)
        hl.addWidget(self.lang_combo)
        self.theme_label = QLabel("الثيم:", header)
        hl.addWidget(self.theme_label)
        self.theme_combo = QComboBox(header)
        self.theme_combo.setObjectName("themeCombo")
        self._theme_labels: list[str] = []
        if self.theme_manager is not None:
            for theme in self.theme_manager.available_themes():
                label = theme["label_ar"] or theme["label"]
                self._theme_labels.append(label)
                self.theme_combo.addItem(label, theme["name"])
            index = self.theme_combo.findData(self.theme_manager.current)
            if index >= 0:
                self.theme_combo.setCurrentIndex(index)
            self.theme_combo.activated.connect(self._choose_theme)
            self.theme_manager.themeChanged.connect(self._theme_applied)
        else:
            self.theme_combo.setEnabled(False)
        hl.addWidget(self.theme_combo)
        self.b_logout = QToolButton(header)
        self.b_logout.setText("تسجيل الخروج")
        self.b_logout.setIcon(icon("logout"))
        self.b_logout.setToolButtonStyle(Qt.ToolButtonStyle.ToolButtonTextBesideIcon)
        self.b_logout.setProperty("role", "ghost")
        self.b_logout.clicked.connect(self.logout)
        hl.addWidget(self.b_logout)

        # ---- toolbar ----
        def action(text: str, glyph: str, role: str, slot) -> QToolButton:
            button = tool_button(text, glyph, self, role)
            button.clicked.connect(lambda _checked=False, s=slot: s())
            return button

        self.b_new = action("مشروع جديد", "new", "secondary", self._toggle_new_save)
        self.b_openp = action("فتح مشروع", "open", "secondary", self.open_project)
        self.b_open = action("فتح فيديو", "video", "secondary", self.open_file)
        self.b_open.setPopupMode(QToolButton.ToolButtonPopupMode.InstantPopup)
        self.open_menu = QMenu(self)
        self.act_main_video = self.open_menu.addAction(icon("video"), "الفيديو الرئيسي")
        self.act_trailer = self.open_menu.addAction(icon("video"), "فيديو التريلر")
        self.act_main_video.triggered.connect(self.open_file)
        self.act_trailer.triggered.connect(self._choose_trailer)
        self.b_open.setMenu(self.open_menu)
        self.b_proc = action("تحويل ورفع", "convert", "primary", self.process)
        self.b_retry = action("إعادة محاولة الفاشل", "retry", "warning", self.upload)
        self.b_pub = action("نشر للخادم", "publish", "primary", self.publish)
        self.b_login = action("تسجيل الدخول", "login", "secondary", self.do_login)
        self.b_cancel = action("إلغاء", "cancel", "danger", self.cancel)

        toolbar = QFrame(self)
        toolbar.setObjectName("toolbar")
        tools = QHBoxLayout(toolbar)
        tools.setContentsMargins(12, 6, 12, 6)
        tools.setSpacing(6)
        for button in (
            self.b_new,
            self.b_openp,
            self.b_open,
            self.b_proc,
            self.b_retry,
            self.b_pub,
            self.b_login,
            self.b_cancel,
        ):
            tools.addWidget(button)
        tools.addStretch(1)
        tools.addWidget(self.mode)

        left = QWidget()
        left.setObjectName("workspace")
        ll = QVBoxLayout(left)
        ll.setContentsMargins(0, 0, 0, 0)
        ll.addWidget(self.tabsmain, 1)
        ll.addWidget(self.mode_panel)
        split = QSplitter(Qt.Orientation.Horizontal)
        split.addWidget(left)
        split.addWidget(self.tabs)
        split.setSizes([640, 760])
        split.setStretchFactor(0, 3)
        split.setStretchFactor(1, 2)
        split.setChildrenCollapsible(False)

        # ---- activity console ----
        console = QFrame(self)
        console.setObjectName("consolePanel")
        console.setProperty("role", "card")
        console_lay = QVBoxLayout(console)
        console_lay.setContentsMargins(10, 6, 10, 8)
        console_lay.setSpacing(4)
        console_head = QHBoxLayout()
        self.console_title = QLabel("وحدة النشاط — Activity Console", console)
        console_title = self.console_title
        console_title.setObjectName("consoleTitle")
        self.transcode_badge = StatusBadge("التحويل: جاهز", "info", console)
        self.upload_badge = StatusBadge("الرفع: جاهز", "info", console)
        console_head.addWidget(console_title)
        console_head.addStretch(1)
        console_head.addWidget(self.transcode_badge)
        console_head.addWidget(self.upload_badge)
        console_lay.addLayout(console_head)
        console_lay.addWidget(self.logbox, 1)

        content = QSplitter(Qt.Orientation.Vertical)
        content.addWidget(split)
        content.addWidget(console)
        content.setSizes([700, 180])
        content.setStretchFactor(0, 4)
        content.setStretchFactor(1, 1)
        content.setChildrenCollapsible(False)

        root = QWidget()
        root.setObjectName("centralWidget")
        lay = QVBoxLayout(root)
        lay.setContentsMargins(0, 0, 0, 0)
        lay.setSpacing(0)
        lay.addWidget(header)
        lay.addWidget(toolbar)
        lay.addWidget(content, 1)
        lay.addWidget(self.bar)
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
    def _choose_language(self, index: int) -> None:
        """Persist and apply the selected UI language at runtime."""
        code = self.lang_combo.itemData(index)
        if isinstance(code, str):
            language().set_language(code)

    def retranslate(self) -> None:
        """Re-apply all language-sensitive text after a language change."""
        tr = language().tr
        app = QApplication.instance()
        if app is not None:
            self.setLayoutDirection(app.layoutDirection())
        self.brand_tag.setText(tr("Cinematic Production & Distribution"))
        self.version_label.setText(f"{tr('الإصدار')} {VERSION}")
        self.lang_label.setText(tr("اللغة:"))
        self.theme_label.setText(tr("الثيم:"))
        for index, label in enumerate(self._theme_labels):
            self.theme_combo.setItemText(index, tr(label))
        self.b_logout.setText(tr("تسجيل الخروج"))
        self.tabsmain.setTabText(0, tr("الفيلم"))
        self.tabsmain.setTabText(1, tr("التريلر"))
        for index, text in enumerate(
            ("بيانات الفيديو", "حالة الرفع", "بيانات النشر", "معالجة الفيديو")
        ):
            self.tabs.setTabText(index, tr(text))
        self.console_title.setText(tr("وحدة النشاط — Activity Console"))
        self.act_main_video.setText(tr("الفيديو الرئيسي"))
        self.act_trailer.setText(tr("فيديو التريلر"))
        self.b_openp.setText(tr("فتح مشروع"))
        self.b_open.setText(tr("فتح فيديو"))
        self.b_proc.setText(tr("تحويل ورفع"))
        self.b_retry.setText(tr("إعادة محاولة الفاشل"))
        self.b_pub.setText(tr("نشر للخادم"))
        self.b_login.setText(tr("تسجيل الدخول"))
        self.b_cancel.setText(tr("إلغاء"))
        self._refresh()

    def _choose_theme(self, index: int) -> None:
        """Apply the selected theme at runtime (no restart required)."""
        if self.theme_manager is None:
            return
        name = self.theme_combo.itemData(index)
        if not isinstance(name, str):
            return
        if not self.theme_manager.apply(name):
            toast(self, "تعذّر تحميل الثيم — تم الرجوع إلى الثيم الافتراضي.", "warning")

    def _theme_applied(self, name: str) -> None:
        """Keep the selector and status badges in sync after a theme change."""
        index = self.theme_combo.findData(name)
        if index >= 0 and self.theme_combo.currentIndex() != index:
            self.theme_combo.setCurrentIndex(index)
        self.log(f"تم تطبيق الثيم: {name}")

    def logout(self) -> None:
        """Forget the remembered session and return to the login screen."""
        if self._busy():
            QMessageBox.information(
                self, APP_NAME, "لا يمكن تسجيل الخروج أثناء عملية جارية."
            )
            return
        self._session_store.clear()
        self.logoutRequested.emit()

    def log(self, msg: str, level: str = "info") -> None:
        """Append a timestamped, colour-coded entry to the activity console."""
        colors = {
            "info": self.theme_manager.color("secondary_text") if self.theme_manager else "#B8B5AE",
            "success": self.theme_manager.color("success") if self.theme_manager else "#3FA77A",
            "warning": self.theme_manager.color("warning") if self.theme_manager else "#D9A441",
            "error": self.theme_manager.color("error") if self.theme_manager else "#CF5C55",
        }
        stamp = html.escape(time.strftime("%H:%M:%S"))
        text = html.escape(msg)
        self.logbox.appendHtml(
            f"<span style='color:#85817A'>[{stamp}]</span> "
            f"<span style='color:{colors.get(level, colors['info'])}'>{text}</span>"
        )

    def _busy(self) -> bool:
        return self.worker is not None and self.worker.isRunning()

    def _limit(self) -> float | None:
        return float(DEMO_MAX_SECONDS) if self.session.demo else None

    def _refresh(self) -> None:
        busy = self._busy()
        full = not self.session.demo
        self.mode.setText(
            language().tr("وضع Demo") if self.session.demo else self.session.email
        )
        self.mode.setProperty("role", "mode")
        self.mode.setProperty(
            "level", "warning" if self.session.demo else "success"
        )
        self.mode.style().unpolish(self.mode)
        self.mode.style().polish(self.mode)
        self.connection.set_status(
            language().tr("وضع Demo") if self.session.demo else language().tr("متصل بالخادم"),
            "warning" if self.session.demo else "success",
        )
        self.account.setText(self.session.email or language().tr("حساب تجريبي"))
        tr = language().tr
        self.transcode_badge.set_status(
            tr("التحويل: مكتمل") if self.result else tr("التحويل: جاهز"),
            "success" if self.result else "info",
        )
        self.upload_badge.set_status(
            tr("الرفع: فاشل") if self._upload_failed else (
                tr("الرفع: مكتمل") if self.playlists else tr("الرفع: جاهز")
            ),
            "error" if self._upload_failed else ("success" if self.playlists else "info"),
        )
        self.b_new.setEnabled(not busy)
        self.b_new.setText(
            language().tr("حفظ مشروع") if self.project else language().tr("مشروع جديد")
        )
        self.b_new.setIcon(icon("open" if self.project else "new"))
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
        # A failed/stopped main upload must never strand the trailer upload.
        if self._upload_target == "main":
            QTimer.singleShot(0, self._start_trailer_upload)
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
        self._upload_target = ""
        self._trailer_upload_started = self._trailer_uploaded = False
        self.upload_status.reset()
        self.panel.clear()
        self.mode_panel.clear()
        self.form.reset()
        self.trailer_tab.clear()
        self.fx_panel.clear_source()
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
            "fx": asdict(self.fx_panel.get_state()),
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
        self.fx_panel.set_state(st.get("fx") or {})
        self.log(f"✓ تم فتح المشروع: {proj.root}")
        self._refresh()

    # ---------- الدخول والقوائم ----------
    def do_login(self) -> None:
        """Ask the application controller to present the cinematic login screen."""
        if self._busy():
            return
        self.loginRequested.emit()

    def apply_session(self, session: auth.Session) -> None:
        """Adopt a newly authenticated session and refresh dependent controls."""
        self.session = session
        self.log(f"تم تسجيل الدخول: {session.email}", "success")
        if self.info:
            keep = self.mode_panel.get_state()
            self.mode_panel.set_source(self.info, self._limit())
            self.mode_panel.apply_state(keep)
        self._refresh()
        self.load_lookups()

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
        self.fx_panel.set_source(info, path)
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

    def _choose_trailer(self) -> None:
        """Open the trailer picker from the split "Open Video" menu."""
        if self._busy():
            return
        self.trailer_tab.choose_source()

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
        if self.trailer_src:
            self.log("سيُحوَّل التريلر تلقائياً بعد اكتمال الفيلم الرئيسي.")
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
                    fx=self.fx_panel.get_state(),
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
        # Retry must re-attempt the trailer too if it has not been pinned yet.
        if self.trailer_result is not None and not self._trailer_uploaded:
            self._trailer_upload_started = False
        title = self._title_or_default()
        self.tabs.setCurrentWidget(self.upload_status)
        self._upload_title = title
        self._upload_exclude = exclude
        if self.result:
            self._do_upload(self.result, is_trailer=False)
        else:
            self._start_trailer_upload()

    def _start_trailer_upload(self) -> None:
        """Upload the trailer m3u8 exactly once, independently of the main upload."""
        if self._trailer_upload_started or self._trailer_uploaded:
            return
        if self.session.demo or self.trailer_result is None:
            return
        self._trailer_upload_started = True
        self._do_upload(self.trailer_result, is_trailer=True)

    def _do_upload(self, result: dict, is_trailer: bool) -> None:
        self._upload_target = "trailer" if is_trailer else "main"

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
        self._start_trailer_upload()

    def _uploaded_trailer(self, built: dict) -> None:
        d = self.project.assets_dir / "trailer"
        self.trailer_playlists = write_playlists(
            Path(self.trailer_result["out_dir"]), d, self._upload_title, built
        )
        self._trailer_uploaded = True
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
        self.trailer_tab.player.shutdown()
        super().closeEvent(e)
