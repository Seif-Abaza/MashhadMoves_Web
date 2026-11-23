"""Local image preparation before uploading to the producer API.

The PHP upload limit is 2 MB per file and the API caps images at 5 MB. Large
camera/Gemini images therefore fail with "failed to upload". This module
downscales images to a fixed default size and compresses them to JPEG locally,
keeping uploads well below the server limits.
"""

from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path

from PIL import Image, ImageOps

from ..config import IMAGE_MAX_BYTES, IMAGE_QUALITY, LANDSCAPE_SIZE, THUMBNAIL_SIZE


class ImagePrepareError(Exception):
    """Raised when an image cannot be opened or compressed within the limit."""


@dataclass(frozen=True)
class ImageTarget:
    """Maximum width/height and byte budget for an uploaded image."""

    width: int
    height: int
    max_bytes: int
    quality: int = 85


LANDSCAPE_TARGET = ImageTarget(*LANDSCAPE_SIZE, IMAGE_MAX_BYTES, IMAGE_QUALITY)
THUMBNAIL_TARGET = ImageTarget(*THUMBNAIL_SIZE, IMAGE_MAX_BYTES, IMAGE_QUALITY)


def prepare_upload_image(path: str | Path, target: ImageTarget) -> Path:
    """Downscale and compress an image into a JPEG next to the source file.

    Args:
        path: Source image path.
        target: Bounding box, byte budget and starting JPEG quality.

    Returns:
        Path to the generated ``*_upload.jpg`` file.

    Raises:
        ImagePrepareError: If the source is missing/invalid or cannot be
            compressed below ``target.max_bytes``.
    """
    src = Path(path)
    if not src.is_file():
        raise ImagePrepareError(f"الصورة غير موجودة: {src}")

    try:
        with Image.open(src) as opened:
            image = ImageOps.exif_transpose(opened)
            image.thumbnail((target.width, target.height), Image.Resampling.LANCZOS)
            if "A" in image.getbands():
                background = Image.new("RGBA", image.size, (255, 255, 255, 255))
                image = Image.alpha_composite(
                    background, image.convert("RGBA")
                ).convert("RGB")
            elif image.mode != "RGB":
                image = image.convert("RGB")

            out = src.with_name(f"{src.stem}_upload.jpg")
            quality = min(95, max(40, target.quality))
            while True:
                image.save(
                    out, format="JPEG", quality=quality, optimize=True, progressive=True
                )
                if out.stat().st_size <= target.max_bytes:
                    return out
                if quality <= 40:
                    break
                quality = max(40, quality - 10)
    except (OSError, ValueError) as exc:
        raise ImagePrepareError(f"تعذّرت معالجة الصورة: {src.name}") from exc

    out.unlink(missing_ok=True)
    raise ImagePrepareError(f"الصورة أكبر من الحد المسموح: {src.name}")
