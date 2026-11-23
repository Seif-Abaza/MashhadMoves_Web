"""نموذج بيانات النشر: يملؤه المنتج يدوياً قبل الإرسال (الاختيار من قوائم الخادم فقط)."""

from pathlib import Path

from PySide6.QtCore import QDate, Qt, QTime, Signal
from PySide6.QtGui import QPixmap
from PySide6.QtWidgets import (
    QComboBox,
    QDateEdit,
    QDoubleSpinBox,
    QFileDialog,
    QFormLayout,
    QGroupBox,
    QHBoxLayout,
    QLabel,
    QLineEdit,
    QListWidget,
    QListWidgetItem,
    QMessageBox,
    QPlainTextEdit,
    QPushButton,
    QScrollArea,
    QSpinBox,
    QTimeEdit,
    QVBoxLayout,
    QWidget,
)

from ..config import MAX_SUBTITLES, REQUIRE_SUBTITLE, SUBTITLE_LANGUAGES
from ..core.images import (
    LANDSCAPE_TARGET,
    THUMBNAIL_TARGET,
    ImagePrepareError,
    prepare_upload_image,
)

IMG_EXT = (".png", ".jpg", ".jpeg", ".webp")
SUB_EXT = (".srt", ".vtt")


class MultiPicker(QWidget):
    """قائمة اختيار متعدد مع بحث — العناصر من الخادم فقط."""

    def __init__(self, placeholder: str):
        super().__init__()
        self.filter = QLineEdit()
        self.filter.setPlaceholderText(placeholder)
        self.list = QListWidget()
        self.list.setMaximumHeight(130)
        lay = QVBoxLayout(self)
        lay.setContentsMargins(0, 0, 0, 0)
        lay.addWidget(self.filter)
        lay.addWidget(self.list)
        self.filter.textChanged.connect(self._filter)

    def set_items(self, items: list[dict]) -> None:
        keep = {str(x) for x in self.selected()}
        self.list.clear()
        for it in items:
            li = QListWidgetItem(str(it.get("name", it["id"])))
            li.setFlags(li.flags() | Qt.ItemIsUserCheckable)
            li.setCheckState(Qt.Checked if str(it["id"]) in keep else Qt.Unchecked)
            li.setData(Qt.UserRole, it["id"])
            self.list.addItem(li)

    def set_selected(self, ids: list) -> None:
        want = {str(x) for x in ids}
        for i in range(self.list.count()):
            it = self.list.item(i)
            it.setCheckState(
                Qt.Checked if str(it.data(Qt.UserRole)) in want else Qt.Unchecked
            )

    def selected(self) -> list:
        return [
            self.list.item(i).data(Qt.UserRole)
            for i in range(self.list.count())
            if self.list.item(i).checkState() == Qt.Checked
        ]

    def _filter(self, text: str) -> None:
        t = text.lower()
        for i in range(self.list.count()):
            self.list.item(i).setHidden(t not in self.list.item(i).text().lower())


class YesNo(QComboBox):
    """يفرض اختياراً صريحاً (لا قيمة افتراضية)."""

    def __init__(self):
        super().__init__()
        self.addItem("— اختر —", None)
        self.addItem("نعم", 1)
        self.addItem("لا", 0)

    def value(self):
        return self.currentData()

    def set_value(self, v) -> None:
        self.setCurrentIndex(max(0, self.findData(v)) if v in (0, 1) else 0)


class FilePicker(QWidget):
    def __init__(self, caption: str, filt: str, preview: bool = False):
        super().__init__()
        self._caption, self._filt = caption, filt
        self.edit = QLineEdit()
        self.btn = QPushButton("استعراض...")
        self.preview = QLabel() if preview else None
        row = QHBoxLayout()
        row.setContentsMargins(0, 0, 0, 0)
        row.addWidget(self.edit, 1)
        row.addWidget(self.btn)
        lay = QVBoxLayout(self)
        lay.setContentsMargins(0, 0, 0, 0)
        lay.addLayout(row)
        if self.preview:
            lay.addWidget(self.preview)
            self.edit.textChanged.connect(self._update_preview)
        self.btn.clicked.connect(self._browse)

    def _browse(self) -> None:
        start = str(Path(self.path()).parent) if self.path() else ""
        p, _ = QFileDialog.getOpenFileName(self, self._caption, start, self._filt)
        if p:
            self.edit.setText(p)

    def _update_preview(self, text: str) -> None:
        pm = QPixmap(text)
        if pm.isNull():
            self.preview.clear()
        else:
            self.preview.setPixmap(pm.scaledToHeight(110, Qt.SmoothTransformation))

    def path(self) -> str:
        return self.edit.text().strip()

    def set_path(self, p: str) -> None:
        self.edit.setText(p)


class SubtitleRow(QWidget):
    generate = Signal(int, str, str)  # (الصف، رمز اللغة، اسم اللغة)

    def __init__(self, idx: int):
        super().__init__()
        self.idx = idx
        self.combo = QComboBox()
        self.combo.addItem("— لا شيء —", None)
        for name, code, label in SUBTITLE_LANGUAGES:
            self.combo.addItem(f"{label} ({name})", (name, code))
        self.file = FilePicker("ملف الترجمة", "Subtitles (*.srt *.vtt)")
        self.btn = QPushButton("توليد تلقائي")
        row = QHBoxLayout(self)
        row.setContentsMargins(0, 0, 0, 0)
        row.addWidget(self.combo)
        row.addWidget(self.file, 1)
        row.addWidget(self.btn)
        self.btn.clicked.connect(self._emit)

    def _emit(self) -> None:
        data = self.combo.currentData()
        if not data:
            QMessageBox.information(self, "الترجمة", "اختر اللغة المطلوبة أولاً.")
            return
        self.generate.emit(self.idx, data[1], data[0])


class PublishForm(QScrollArea):
    generate_requested = Signal(int, str, str)
    refresh_requested = Signal()

    def __init__(self):
        super().__init__()
        self.setWidgetResizable(True)
        self.setLayoutDirection(Qt.RightToLeft)
        body = QWidget()
        self.setWidget(body)
        root = QVBoxLayout(body)

        self.status = QLabel("القوائم لم تُحمَّل بعد.")
        self.btn_refresh = QPushButton("تحديث القوائم من الخادم")
        self.btn_refresh.clicked.connect(self.refresh_requested)
        top = QHBoxLayout()
        top.addWidget(self.status, 1)
        top.addWidget(self.btn_refresh)
        root.addLayout(top)

        # --- أساسي ---
        g = QGroupBox("البيانات الأساسية *")
        f = QFormLayout(g)
        self.name = QLineEdit()
        self.type = QComboBox()
        self.channel = QComboBox()
        self.channel_label = QLabel("القناة *")
        self.cat = MultiPicker("بحث في التصنيفات...")
        self.lang = MultiPicker("بحث في اللغات...")
        self.cast = MultiPicker("بحث في الممثلين...")
        self.release = QDateEdit(QDate.currentDate())
        self.release.setCalendarPopup(True)
        self.release.setDisplayFormat("yyyy-MM-dd")
        f.addRow("العنوان *", self.name)
        f.addRow("النوع (Type) *", self.type)
        f.addRow(self.channel_label, self.channel)
        f.addRow("التصنيف (Category) *", self.cat)
        f.addRow("اللغة (Language) *", self.lang)
        f.addRow("الممثلون (Cast) *", self.cast)
        f.addRow("تاريخ الإصدار *", self.release)
        root.addWidget(g)
        self.type.currentIndexChanged.connect(self._type_changed)

        # --- الفيديو ---
        g = QGroupBox("ملف الفيديو *")
        f = QFormLayout(g)
        self.premium, self.is_title, self.download = YesNo(), YesNo(), YesNo()
        self.duration = QTimeEdit()
        self.duration.setDisplayFormat("HH:mm:ss")
        self.video_m3u8 = QComboBox()
        self.video_note = QLabel()
        self.video_note.setStyleSheet("color:#888;")
        self.video_note.setWordWrap(True)
        self._playlists: dict | None = None
        self._pending: dict | None = None
        self._lookups_loaded = False
        f.addRow("نوع الرفع", QLabel("Server Video"))
        f.addRow("Is Premium *", self.premium)
        f.addRow("Is Title *", self.is_title)
        f.addRow("Is Download *", self.download)
        f.addRow("مدة الفيديو *", self.duration)
        f.addRow("ملف m3u8 *", self.video_m3u8)
        f.addRow("", self.video_note)
        root.addWidget(g)
        self.set_video_playlists(None)

        # --- التريلر ---
        g = QGroupBox("التريلر *")
        f = QFormLayout(g)
        self.trailer_m3u8 = FilePicker("اختر m3u8 الخاص بالتريلر", "M3U8 (*.m3u8)")
        f.addRow("نوع التريلر", QLabel("Server Video"))
        f.addRow("ملف m3u8 *", self.trailer_m3u8)
        f.addRow(
            "",
            QLabel(
                "عالج فيديو التريلر بنفس التطبيق (فتح ← تحويل ← رفع) ثم اختر ملف m3u8 الناتج."
            ),
        )
        root.addWidget(g)

        # --- الترجمة ---
        g = QGroupBox("الترجمة (Subtitle)" + (" *" if REQUIRE_SUBTITLE else ""))
        v = QVBoxLayout(g)
        self.sub_rows = [SubtitleRow(i) for i in range(MAX_SUBTITLES)]
        for r in self.sub_rows:
            r.generate.connect(self.generate_requested)
            v.addWidget(r)
        v.addWidget(
            QLabel(
                "«توليد تلقائي» يفرّغ كلام الفيديو الأساسي بـ Whisper ثم يترجمه للغة المختارة محلياً."
            )
        )
        root.addWidget(g)

        # --- الوصف والوسائط ---
        g = QGroupBox("الوصف والوسائط *")
        f = QFormLayout(g)
        self.desc = QPlainTextEdit()
        self.desc.setFixedHeight(90)
        self.thumb = FilePicker(
            "الصورة العمودية (Thumbnail)",
            "Images (*.png *.jpg *.jpeg *.webp)",
            preview=True,
        )
        self.land = FilePicker(
            "الصورة الأفقية (Landscape)",
            "Images (*.png *.jpg *.jpeg *.webp)",
            preview=True,
        )
        self.rent, self.comment, self.like = YesNo(), YesNo(), YesNo()
        self.price = QDoubleSpinBox()
        self.price.setRange(0, 100000)
        self.price.setDecimals(2)
        self.rent_day = QSpinBox()
        self.rent_day.setRange(0, 3650)
        f.addRow("الوصف *", self.desc)
        f.addRow("Thumbnail *", self.thumb)
        f.addRow("Landscape *", self.land)
        f.addRow("Is Rent *", self.rent)
        f.addRow("سعر الإيجار", self.price)
        f.addRow("أيام الإيجار", self.rent_day)
        f.addRow("Is Comment *", self.comment)
        f.addRow("Is Like *", self.like)
        root.addWidget(g)
        root.addStretch(1)
        self.rent.currentIndexChanged.connect(self._rent_changed)
        self._rent_changed()
        self._type_changed()

    # ---------- واجهة للنافذة الرئيسية ----------
    def title(self) -> str:
        return self.name.text().strip()

    def set_title(self, t: str) -> None:
        self.name.setText(t)

    def set_duration(self, seconds: float) -> None:
        s = round(seconds)
        self.duration.setTime(QTime(s // 3600 % 24, s % 3600 // 60, s % 60))

    # ----- ملف m3u8 للفيديو: تلقائي للجودة الواحدة، ComboBox عند تعدد الجودات -----
    def set_video_playlists(
        self, files: dict | None, choice: str | None = None
    ) -> None:
        """files = {"master": path, "variants": {"720p": path, ...}}. الافتراضي 720p."""
        self._playlists = files
        cb = self.video_m3u8
        cb.blockSignals(True)
        cb.clear()
        if not files or not files.get("master"):
            cb.addItem("— أكمل التحويل والرفع أولاً —", None)
            cb.setEnabled(False)
            self.video_note.setText("يُعبَّأ تلقائياً بعد اكتمال «تحويل ورفع».")
            cb.blockSignals(False)
            return
        variants: dict = files.get("variants") or {}
        names = sorted(variants, key=lambda n: -int(n.rstrip("p")))  # الأعلى أولاً
        if len(names) <= 1:
            only = names[0] if names else "?"
            cb.addItem(
                f"Master — {only} (تلقائي)", {"key": "master", "path": files["master"]}
            )
            cb.setEnabled(False)
            self.video_note.setText("جودة واحدة: اختير ملف m3u8 تلقائياً.")
        else:
            for n in names:
                cb.addItem(
                    f"{n} — {Path(variants[n]).name}", {"key": n, "path": variants[n]}
                )
            cb.addItem(
                f"Master (تكيّفي — كل الجودات) — {Path(files['master']).name}",
                {"key": "master", "path": files["master"]},
            )
            cb.setEnabled(True)
            self.video_note.setText("اختر الجودة الافتراضية للفيديو (الافتراضي 720p).")
            keys = [cb.itemData(i)["key"] for i in range(cb.count())]
            if choice in keys:
                want = choice
            elif "720p" in keys:
                want = "720p"
            else:  # أعلى جودة ≤ 720 وإلا الأدنى
                heights = sorted(int(n.rstrip("p")) for n in names)
                lower = [h for h in heights if h <= 720]
                want = f"{(lower[-1] if lower else heights[0])}p"
            cb.setCurrentIndex(keys.index(want))
        cb.blockSignals(False)

    def video_playlist_path(self) -> str:
        d = self.video_m3u8.currentData()
        return d["path"] if d else ""

    # ----- حفظ/استرجاع حالة النموذج (للمشاريع) -----
    def _current_ids(self) -> dict:
        t = self.type.currentData()
        return {
            "type_id": t["id"] if t else None,
            "channel_id": self.channel.currentData(),
            "category_id": self.cat.selected(),
            "language_id": self.lang.selected(),
            "cast_id": self.cast.selected(),
        }

    def _apply_ids(self) -> None:
        """يطبّق الاختيارات المحفوظة بعد تحميل قوائم الخادم (وإلا تبقى معلّقة ولا تُفقد)."""
        if not self._lookups_loaded or self._pending is None:
            return
        p, self._pending = self._pending, None
        for i in range(self.type.count()):
            d = self.type.itemData(i)
            if d and str(d["id"]) == str(p.get("type_id")):
                self.type.setCurrentIndex(i)
                break
        else:
            self.type.setCurrentIndex(0)
        ci = next(
            (
                i
                for i in range(self.channel.count())
                if self.channel.itemData(i) is not None
                and str(self.channel.itemData(i)) == str(p.get("channel_id"))
            ),
            0,
        )
        self.channel.setCurrentIndex(ci)
        self.cat.set_selected(p.get("category_id") or [])
        self.lang.set_selected(p.get("language_id") or [])
        self.cast.set_selected(p.get("cast_id") or [])
        self._type_changed()

    def get_state(self, rel=lambda path, sub: path) -> dict:
        """rel(path, sub): يحوّل مسار ملف إلى مسار المشروع (وينسخه إليه إن كان خارجياً)."""
        ids = dict(self._pending) if self._pending is not None else self._current_ids()
        t = self.duration.time()
        pl = None
        if self._playlists and self._playlists.get("master"):
            d = self.video_m3u8.currentData()
            pl = {
                "master": rel(self._playlists["master"], "playlists"),
                "variants": {
                    k: rel(v, "playlists")
                    for k, v in (self._playlists.get("variants") or {}).items()
                },
                "choice": d["key"] if d else None,
            }
        subs = []
        for r in self.sub_rows:
            lang = r.combo.currentData()
            subs.append(
                {
                    "lang": lang[1] if lang else None,
                    "file": rel(r.file.path(), "subtitles"),
                }
            )
        return {
            **ids,
            "name": self.title(),
            "release_date": self.release.date().toString("yyyy-MM-dd"),
            "is_premium": self.premium.value(),
            "is_title": self.is_title.value(),
            "is_download": self.download.value(),
            "duration": t.hour() * 3600 + t.minute() * 60 + t.second(),
            "video_playlists": pl,
            "trailer": rel(self.trailer_m3u8.path(), "trailer"),
            "subtitles": subs,
            "description": self.desc.toPlainText(),
            "thumbnail": rel(self.thumb.path(), "thumbnail"),
            "landscape": rel(self.land.path(), "landscape"),
            "is_rent": self.rent.value(),
            "price": self.price.value(),
            "rent_day": self.rent_day.value(),
            "is_comment": self.comment.value(),
            "is_like": self.like.value(),
        }

    def set_state(self, st: dict, to_abs=lambda path: path) -> None:
        self.name.setText(st.get("name", ""))
        d = QDate.fromString(st.get("release_date") or "", "yyyy-MM-dd")
        self.release.setDate(d if d.isValid() else QDate.currentDate())
        for key, w in (
            ("is_premium", self.premium),
            ("is_title", self.is_title),
            ("is_download", self.download),
            ("is_rent", self.rent),
            ("is_comment", self.comment),
            ("is_like", self.like),
        ):
            w.set_value(st.get(key))
        self.price.setValue(float(st.get("price") or 0))
        self.rent_day.setValue(int(st.get("rent_day") or 0))
        self.set_duration(float(st.get("duration") or 0))
        self.desc.setPlainText(st.get("description", ""))
        self.thumb.set_path(to_abs(st.get("thumbnail", "")))
        self.land.set_path(to_abs(st.get("landscape", "")))
        self.trailer_m3u8.set_path(to_abs(st.get("trailer", "")))
        saved = st.get("subtitles") or []
        for i, r in enumerate(self.sub_rows):
            e = saved[i] if i < len(saved) else {}
            idx = next(
                (
                    j
                    for j in range(1, r.combo.count())
                    if r.combo.itemData(j)[1] == e.get("lang")
                ),
                0,
            )
            r.combo.setCurrentIndex(idx)
            r.file.set_path(to_abs(e.get("file", "")))
        pl = st.get("video_playlists")
        if pl and pl.get("master"):
            self.set_video_playlists(
                {
                    "master": to_abs(pl["master"]),
                    "variants": {
                        k: to_abs(v) for k, v in (pl.get("variants") or {}).items()
                    },
                },
                pl.get("choice"),
            )
        else:
            self.set_video_playlists(None)
        self._pending = {
            k: st.get(k)
            for k in ("type_id", "channel_id", "category_id", "language_id", "cast_id")
        }
        self._apply_ids()

    def reset(self) -> None:
        self.set_state({})

    def set_subtitle_path(self, row: int, p: str) -> None:
        self.sub_rows[row].file.set_path(p)

    def set_generate_enabled(self, on: bool) -> None:
        for r in self.sub_rows:
            r.btn.setEnabled(on)

    def set_lookups(self, d: dict) -> None:
        keep = self._pending if self._pending is not None else self._current_ids()
        self.type.blockSignals(True)
        self.type.clear()
        self.type.addItem("— اختر —", None)
        for t in d.get("types", []):
            self.type.addItem(str(t.get("name", t["id"])), t)
        self.type.blockSignals(False)
        self.channel.clear()
        self.channel.addItem("— اختر —", None)
        for c in d.get("channels", []):
            self.channel.addItem(str(c.get("name", c["id"])), c["id"])
        self.cat.set_items(d.get("categories", []))
        self.lang.set_items(d.get("languages", []))
        self.cast.set_items(d.get("casts", []))
        self._lookups_loaded = True
        self._pending = keep
        self._apply_ids()
        self._type_changed()
        self.status.setText(
            f"تم تحميل: {len(d.get('categories', []))} تصنيف، "
            f"{len(d.get('languages', []))} لغة، {len(d.get('casts', []))} ممثل."
        )

    # ---------- منطق داخلي ----------
    def _type_changed(self) -> None:
        t = self.type.currentData()
        show = bool(t) and int(t.get("type", 0)) == 6
        self.channel.setVisible(show)
        self.channel_label.setVisible(show)

    def _rent_changed(self) -> None:
        on = self.rent.value() == 1
        self.price.setEnabled(on)
        self.rent_day.setEnabled(on)

    @staticmethod
    def _m3u8_ok(path: str) -> bool:
        try:
            with open(path, "r", encoding="utf-8") as fh:
                return fh.readline().strip().startswith("#EXTM3U")
        except (OSError, UnicodeDecodeError):
            return False

    def _need_file(self, errs: list, path: str, exts: tuple, label: str) -> bool:
        if not path:
            errs.append(f"{label}: مطلوب")
        elif not Path(path).is_file():
            errs.append(f"{label}: الملف غير موجود")
        elif not path.lower().endswith(exts):
            errs.append(f"{label}: الامتداد يجب أن يكون {' / '.join(exts)}")
        else:
            return True
        return False

    def collect(self) -> tuple[dict, dict, list]:
        """يعيد (الحقول، الملفات، الأخطاء). لا يُرسل شيء إن وُجدت أخطاء."""
        e: list[str] = []
        f: dict = {}
        files: dict = {}

        f["name"] = self.title()
        if len(f["name"]) < 2:
            e.append("العنوان: حرفان على الأقل")
        t = self.type.currentData()
        if not t:
            e.append("النوع (Type): مطلوب")
        else:
            f["type_id"], f["video_type"] = t["id"], t["type"]
            if int(t["type"]) == 6:
                if self.channel.currentData() is None:
                    e.append("القناة: مطلوبة لهذا النوع")
                else:
                    f["channel_id"] = self.channel.currentData()
        for key, w, label in (
            ("category_id", self.cat, "التصنيف"),
            ("language_id", self.lang, "اللغة"),
            ("cast_id", self.cast, "الممثلون"),
        ):
            ids = w.selected()
            if not ids:
                e.append(f"{label}: اختر عنصراً واحداً على الأقل")
            f[key] = ids
        f["release_date"] = self.release.date().toString("yyyy-MM-dd")

        f["video_upload_type"] = "server_video"
        f["trailer_type"] = "server_video"
        f["subtitle_type"] = "server_video"
        for key, w, label in (
            ("is_premium", self.premium, "Is Premium"),
            ("is_title", self.is_title, "Is Title"),
            ("is_download", self.download, "Is Download"),
            ("is_rent", self.rent, "Is Rent"),
            ("is_comment", self.comment, "Is Comment"),
            ("is_like", self.like, "Is Like"),
        ):
            if w.value() is None:
                e.append(f"{label}: اختر نعم أو لا")
            else:
                f[key] = w.value()
        # 0 يعني "لا شيء" ويُقبل من الخادم في الحالتين (عادي أو إيجار).
        f["price"], f["rent_day"] = self.price.value(), self.rent_day.value()

        if self.duration.time() == QTime(0, 0, 0):
            e.append("مدة الفيديو: مطلوبة")
        f["video_duration"] = self.duration.time().toString("HH:mm:ss")

        vp, tp = self.video_playlist_path(), self.trailer_m3u8.path()
        if not vp:
            e.append("ملف m3u8 للفيديو: أكمل «تحويل ورفع» أولاً")
        elif self._need_file(e, vp, (".m3u8",), "ملف m3u8 للفيديو"):
            if not self._m3u8_ok(vp):
                e.append("ملف m3u8 للفيديو: ليس قائمة HLS صالحة")
            files["video_320"] = vp
        if self._need_file(e, tp, (".m3u8",), "ملف m3u8 للتريلر"):
            if not self._m3u8_ok(tp):
                e.append("ملف m3u8 للتريلر: ليس قائمة HLS صالحة")
            files["trailer"] = tp

        slot, used = 0, set()
        for r in self.sub_rows:
            lang, path = r.combo.currentData(), r.file.path()
            if not lang and not path:
                continue
            if not lang or not path:
                e.append("الترجمة: كل صف يحتاج لغة وملفاً معاً")
                continue
            if lang[1] in used:
                e.append(f"الترجمة: اللغة {lang[0]} مكررة")
            used.add(lang[1])
            if self._need_file(e, path, SUB_EXT, f"ملف الترجمة ({lang[0]})"):
                slot += 1
                f[f"subtitle_lang_{slot}"] = lang[0]
                files[f"subtitle_{slot}"] = path
        if REQUIRE_SUBTITLE and slot == 0:
            e.append("الترجمة: أضف ترجمة واحدة على الأقل")

        f["description"] = self.desc.toPlainText().strip()
        if not f["description"]:
            e.append("الوصف: مطلوب")
        for field, picker, label, target in (
            ("thumbnail", self.thumb, "Thumbnail", THUMBNAIL_TARGET),
            ("landscape", self.land, "Landscape", LANDSCAPE_TARGET),
        ):
            if not self._need_file(e, picker.path(), IMG_EXT, label):
                continue
            try:
                files[field] = str(prepare_upload_image(picker.path(), target))
            except ImagePrepareError as exc:
                e.append(f"{label}: {exc}")
        return f, files, e
