"""إعادة كتابة قوائم HLS لتشير إلى روابط البوابة + CID، وبناء master.m3u8 بالوسوم القياسية."""

import json
import re
from collections.abc import Callable
from pathlib import Path
from typing import Any

from ..config import ipfs_gateway_origin, ipfs_gateway_url


def rewrite_variant(text: str, url_for: Callable[[str], str]) -> str:
    out = []
    for line in text.splitlines():
        s = line.strip()
        if s.startswith("#EXT-X-MAP:"):
            m = re.search(r'URI="([^"]+)"', s)
            if m:
                s = s.replace(m.group(1), url_for(m.group(1)))
            out.append(s)
        elif s and not s.startswith("#"):
            out.append(url_for(s))
        else:
            out.append(line)
    return "\n".join(out) + "\n"


def normalize_gateway_urls(text: str, origin: str, legacy_base: str) -> str:
    """Replace a client-facing gateway prefix with the origin the API requires."""
    if legacy_base.rstrip("/") == origin.rstrip("/"):
        return text
    return text.replace(
        f"{legacy_base.rstrip('/')}/ipfs/", f"{origin.rstrip('/')}/ipfs/"
    )


def normalize_metadata(
    meta: dict[str, Any], origin: str, legacy_base: str
) -> dict[str, Any]:
    """Return metadata with an origin gateway and origin-based rendition URLs."""
    if legacy_base.rstrip("/") == origin.rstrip("/"):
        return meta
    out: dict[str, Any] = dict(meta)
    out["gateway"] = origin
    renditions: list[dict[str, Any]] = []
    for rendition in out.get("renditions", []):
        item: dict[str, Any] = dict(rendition)
        if isinstance(item.get("url"), str):
            item["url"] = normalize_gateway_urls(item["url"], origin, legacy_base)
        renditions.append(item)
    out["renditions"] = renditions
    return out


def prepare_playlist_files(files: dict[str, str]) -> dict[str, str]:
    """Rewrite the master playlist and vp_meta when the gateway has a path.

    Older projects store ``{gateway}/ipfs/{cid}`` URLs, where ``gateway`` is
    the client-facing base (e.g. ``https://host/vp-ipfs``). The API validator
    requires ``https://host/ipfs/{cid}`` and an origin-only ``vp_meta.gateway``.
    """
    legacy_base: str = ipfs_gateway_url()
    origin: str = ipfs_gateway_origin()
    if legacy_base.rstrip("/") == origin.rstrip("/"):
        return files

    out: dict[str, str] = dict(files)
    master = out.get("video_320")
    if master and Path(master).is_file():
        source = Path(master)
        text = normalize_gateway_urls(
            source.read_text(encoding="utf-8"), origin, legacy_base
        )
        target = source.with_name(f"{source.stem}_https{source.suffix}")
        target.write_text(text, encoding="utf-8")
        out["video_320"] = str(target)

    meta_path = out.get("vp_meta")
    if meta_path and Path(meta_path).is_file():
        source = Path(meta_path)
        meta = json.loads(source.read_text(encoding="utf-8"))
        target = source.with_name(f"{source.stem}_https{source.suffix}")
        target.write_text(
            json.dumps(
                normalize_metadata(meta, origin, legacy_base),
                indent=2,
                ensure_ascii=False,
            ),
            encoding="utf-8",
        )
        out["vp_meta"] = str(target)

    return out


def build_master(renditions: list[dict[str, Any]], meta: dict[str, Any]) -> str:
    """master واحد دائماً (حتى مع جودة واحدة) — كل المشغّلات تتعامل مع شكل موحّد."""
    lines = [
        "#EXTM3U",
        "#EXT-X-VERSION:7",
        "#EXT-X-INDEPENDENT-SEGMENTS",
        f"#VP-TITLE:{meta['title']}",
        f"#VP-DURATION:{meta['duration']:.3f}",
        f"#VP-MODE:{meta.get('mode', 'auto')}",
        f"#VP-RENDITIONS:{','.join(r['name'] for r in renditions)}",
        f"#VP-GATEWAY:{meta['gateway']}",
    ]
    for r in sorted(renditions, key=lambda x: x["bandwidth"]):  # تصاعدياً
        attrs = [f"BANDWIDTH={r['bandwidth']}"]
        if r.get("avg"):
            attrs.append(f"AVERAGE-BANDWIDTH={r['avg']}")
        if r.get("width"):
            attrs.append(f"RESOLUTION={r['width']}x{r['res_h']}")
        if r.get("fps"):
            attrs.append(f"FRAME-RATE={r['fps']:.3f}")
        if r.get("codecs"):
            attrs.append(f'CODECS="{r["codecs"]}"')
        attrs.append(f'NAME="{r["name"]}"')
        lines.append("#EXT-X-STREAM-INF:" + ",".join(attrs))
        lines.append(r["url"])
    return "\n".join(lines) + "\n"
