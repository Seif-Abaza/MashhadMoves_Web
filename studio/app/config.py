"""إعدادات داخلية ثابتة — لا تُعرض ولا تُعدَّل من الواجهة أبداً."""

import os
from pathlib import Path
from urllib.parse import urlparse

APP_NAME = "MashhadMovies Studio"
WORK_ROOT = Path(os.environ.get("VP_WORKDIR", Path.home() / ".videopipeline_studio"))

SEGMENT_SECONDS = 4
# (الارتفاع الأقصر للإطار، معدل البت kbps) — مطابق لحزمة VideoPipeline
LADDER = [
    (1080, 5000),
    (720, 2800),
    (480, 1400),
    (360, 800),
]  # تنازلي؛ السقف 1080 (لا 4K/1440)
AUDIO_KBPS = 128
DEMO_MAX_SECONDS = 10  # حد التحويل في وضع Demo

# مسارات API الخاصة بالمنتج (نسبة إلى api_base_url) — داخلية فقط
API_PATHS = {
    "login": "/producer/login",
    "types": "/producer/types",
    "channels": "/producer/channels",
    "categories": "/producer/categories",
    "languages": "/producer/languages",
    "casts": "/producer/casts",
    "videos": "/producer/videos",
}

# الترجمة (Whisper عبر faster-whisper + argostranslate للترجمة بين اللغات)
WHISPER_MODEL = os.environ.get("VP_WHISPER_MODEL", "small")
SUBTITLE_FORMAT = "srt"  # srt | vtt
MAX_SUBTITLES = 3  # الخادم يقبل subtitle_1..3
REQUIRE_SUBTITLE = False  # الترجمة اختيارية: الخادم لا يفرض وجود ترجمة
SUBTITLE_LANGUAGES = [  # (الاسم المُرسل للخادم، رمز اللغة، العرض)
    ("Arabic", "ar", "العربية"),
    ("English", "en", "الإنجليزية"),
    ("French", "fr", "الفرنسية"),
    ("Spanish", "es", "الإسبانية"),
    ("German", "de", "الألمانية"),
    ("Russian", "ru", "الروسية"),
    ("Turkish", "tr", "التركية"),
    ("Persian", "fa", "الفارسية"),
    ("Hindi", "hi", "الهندية"),
    ("Urdu", "ur", "الأردية"),
    ("Chinese", "zh", "الصينية"),
    ("Japanese", "ja", "اليابانية"),
    ("Korean", "ko", "الكورية"),
    ("Italian", "it", "الإيطالية"),
    ("Portuguese", "pt", "البرتغالية"),
]
MAX_DURATION = 3600  # مطابق لـ VP_MAX_DURATION
UPLOAD_RETRIES = 3
UPLOAD_WORKERS = 4  # عدد خيوط الرفع المتزامن إلى Kubo

# إعدادات الصور الافتراضية قبل الرفع: تُصغَّر محلياً وتُضغط لتفادي حدود PHP
# (upload_max_filesize=2M) وحد الخادم (5MB). الأبعاد (العرض، الارتفاع).
LANDSCAPE_SIZE = (1280, 720)
THUMBNAIL_SIZE = (720, 1280)
IMAGE_MAX_BYTES = 1_500_000
IMAGE_QUALITY = 85

_INTERNAL = {
    "ipfs_gateway_url": "https://192.168.1.7/vp-ipfs",  # <-- غيّره هنا في الكود فقط
    "ipfs_api_url": "http://192.168.1.7:5001",  # عقدة Kubo المحلية (RPC)
    "api_base_url": "https://192.168.1.7/public/api",  # خادم Laravel (المسارات في API_PATHS)
}


def ipfs_gateway_url() -> str:
    return os.environ.get("VP_IPFS_GATEWAY_URL", _INTERNAL["ipfs_gateway_url"]).rstrip(
        "/"
    )


def ipfs_api_url() -> str:
    return os.environ.get("VP_IPFS_API_URL", _INTERNAL["ipfs_api_url"]).rstrip("/")


def api_base_url() -> str:
    return os.environ.get("VP_API_BASE_URL", _INTERNAL["api_base_url"]).rstrip("/")


def ipfs_gateway_origin() -> str:
    """Origin (scheme + host) used in m3u8 URIs and ``vp_meta.gateway``.

    The client-facing gateway URL may contain a path such as ``/vp-ipfs``,
    but the server validators require URIs on ``https://<host>/ipfs/{cid}``.
    """
    configured: str = ipfs_gateway_url()
    parsed = urlparse(configured)
    if parsed.scheme and parsed.netloc:
        return f"{parsed.scheme}://{parsed.netloc}"
    return configured
