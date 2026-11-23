"""مراحل الرفع/التثبيت وتوليد m3u8 النهائي (تُنفَّذ داخل عامل خلفي).

الترتيب: مقاطع وinit (متزامن) ← تحقق تثبيت دفعي ← قوائم الجودات (بروابط CID) ← master.
القوائم تُرفع دائماً من جديد (صغيرة، ومحتواها يتغير بتغير الجودات) بينما المقاطع تُستأنف من خريطة CID.
"""

import json
import shutil
import threading
from concurrent.futures import ThreadPoolExecutor, as_completed
from pathlib import Path

from ..config import UPLOAD_WORKERS, ipfs_api_url, ipfs_gateway_origin, ipfs_gateway_url
from .ipfs import CidMap, IpfsClient, IpfsError
from .playlist import build_master, rewrite_variant

PL, MS = "القوائم الفرعية", "master.m3u8"


class PartialUpload(Exception):
    def __init__(self, count: int, failed_rungs: list[str], ok_rungs: list[str]):
        super().__init__(
            f"فشل رفع/تثبيت {count} ملف في: {', '.join(failed_rungs)} — "
            "أعد المحاولة (الأجزاء الناجحة لن تُرفع ثانية)"
        )
        self.failed_rungs, self.ok_rungs = failed_rungs, ok_rungs


def _partial(failed, rends) -> PartialUpload:
    fr = sorted({n for n, _ in failed})
    return PartialUpload(
        len(failed), fr, [r["name"] for r in rends if r["name"] not in fr]
    )


def upload_and_build(w, result: dict, title: str, exclude=frozenset()) -> dict:
    out = Path(result["out_dir"])
    # m3u8 URIs and vp_meta must use the gateway ORIGIN; the client-facing
    # base URL (which may include /vp-ipfs) is only for discovery/connectivity.
    gw = ipfs_gateway_origin()
    client = IpfsClient(ipfs_api_url(), ipfs_gateway_url())
    cmap = CidMap(out / "cid_map.json")
    rends = [r for r in result["renditions"] if r["name"] not in exclude]
    if not rends:
        raise RuntimeError("لا توجد جودات للنشر")
    if exclude:
        w.log.emit("استبعاد الجودات: " + ", ".join(sorted(exclude)))

    w.log.emit("فحص الاتصال بالإنترنت وبوابة IPFS وعقدة Kubo...")
    client.check_ready()
    w.log.emit("الاتصال سليم.")

    stat = {
        r["name"]: {"done": 0, "total": len(r["files"]), "failed": 0} for r in rends
    }
    stat[PL] = {"done": 0, "total": len(rends), "failed": 0}
    stat[MS] = {"done": 0, "total": 1, "failed": 0}
    total = sum(s["total"] for s in stat.values())
    counter, lock = [0], threading.Lock()

    def emit(key: str) -> None:
        with lock:
            s = stat[key]
            msg = f"{key}: {s['done']}/{s['total']}" + (
                f" (فاشل {s['failed']})" if s["failed"] else ""
            )
            snap, pct = {k: dict(v) for k, v in stat.items()}, int(
                counter[0] / total * 100
            )
        w.progress.emit(pct, msg)
        w.status.emit(snap)

    def tick(key: str, ok: bool = True) -> None:
        with lock:
            stat[key]["done" if ok else "failed"] += 1
            counter[0] += 1
        emit(key)

    # ---- 1) المقاطع وملفات init (متزامن) ----
    pending, failed, uploaded = [], [], []
    for r in rends:
        for rel in r["files"]:
            if cmap.pinned(rel):
                tick(r["name"])
            else:
                pending.append((r["name"], rel))
    if pending:
        w.log.emit(f"رفع وتثبيت {len(pending)} ملف بـ {UPLOAD_WORKERS} خيوط...")
        ex = ThreadPoolExecutor(UPLOAD_WORKERS)
        try:
            futs = {
                ex.submit(client.upload_pin, out / rel): (name, rel)
                for name, rel in pending
            }
            for fut in as_completed(futs):
                name, rel = futs[fut]
                try:
                    cmap.set_cid(rel, fut.result())
                    uploaded.append((name, rel))
                    tick(name)
                except IpfsError as e:
                    failed.append((name, rel))
                    tick(name, ok=False)
                    w.log.emit(f"✗ {e}")
                if w.cancelled:
                    raise InterruptedError("أُلغيت العملية")
        except BaseException:
            ex.shutdown(wait=True, cancel_futures=True)
            cmap.save()
            raise
        ex.shutdown(wait=True)

        w.log.emit("التحقق من التثبيت (دفعة واحدة)...")
        ok = client.verify_pinned([cmap.cid(rel) for _, rel in uploaded])
        for name, rel in uploaded:
            if cmap.cid(rel) in ok:
                cmap.mark_pinned(rel)
            else:
                failed.append((name, rel))
                with lock:
                    stat[name]["done"] -= 1
                    stat[name]["failed"] += 1
                w.log.emit(f"✗ لم يُتحقق من تثبيت {rel}")
        cmap.save()
        emit(rends[0]["name"])
    if failed:
        raise _partial(failed, rends)

    # ---- 2) قوائم الجودات (روابط كاملة) ثم master ----
    def put_playlist(key: str, rung: str, rel: str, path: Path) -> bool:
        try:
            cmap.set(rel, client.upload_pin(path, verify=True), True)
            tick(key)
            return True
        except IpfsError as e:
            tick(key, ok=False)
            failed.append((rung, rel))
            w.log.emit(f"✗ {e}")
            return False

    url = lambda rel: f"{gw}/ipfs/{cmap.cid(rel)}"
    for r in rends:
        vd = r["dir"]
        text = (out / vd / "index.m3u8").read_text(encoding="utf-8")
        p = out / vd / "index.ipfs.m3u8"
        p.write_text(
            rewrite_variant(text, lambda n, vd=vd: url(f"{vd}/{n}")), encoding="utf-8"
        )
        key = f"{vd}/index.m3u8"
        if put_playlist(PL, r["name"], key, p):
            r["url"] = url(key)
        if w.cancelled:
            raise InterruptedError("أُلغيت العملية")
    if failed:
        cmap.save()
        raise _partial(failed, rends)

    meta = {
        "title": title,
        "duration": result["duration"],
        "gateway": gw,
        "mode": result.get("mode", "auto"),
    }
    master = build_master(rends, meta)
    mp = out / "master.ipfs.m3u8"
    mp.write_text(master, encoding="utf-8")
    if not put_playlist(MS, "master", "master.m3u8", mp):
        cmap.save()
        raise PartialUpload(1, ["master.m3u8"], [])  # لا فائدة من استبعاد جودات هنا
    cmap.save()

    return {
        "master_text": master,
        "master_cid": cmap.cid("master.m3u8"),
        "master_url": url("master.m3u8"),
        "metadata": {
            "title": title,
            "duration": result["duration"],
            "has_audio": result["has_audio"],
            "mode": meta["mode"],
            "gateway": gw,
            "renditions": [
                {
                    k: r.get(k)
                    for k in (
                        "name",
                        "width",
                        "res_h",
                        "kbps",
                        "bandwidth",
                        "avg",
                        "fps",
                        "codecs",
                        "url",
                    )
                }
                for r in rends
            ],
            "master_cid": cmap.cid("master.m3u8"),
            "cid_map": {k: v["cid"] for k, v in cmap.data.items()},
        },
    }


def write_playlists(
    out_dir: Path, playlists_dir: Path, title: str, built: dict
) -> dict:
    """يكتب في مجلد المشروع: master + قائمة كل جودة (بروابط CID) + JSON الوصفي. يعيد المسارات."""
    safe = (
        "".join(c if c.isalnum() or c in "-_ " else "_" for c in title).strip()
        or "video"
    )
    shutil.rmtree(playlists_dir, ignore_errors=True)
    playlists_dir.mkdir(parents=True)
    master = playlists_dir / f"{safe}_master.m3u8"
    meta = playlists_dir / f"{safe}.json"
    master.write_text(built["master_text"], encoding="utf-8")
    meta.write_text(
        json.dumps(built["metadata"], indent=2, ensure_ascii=False), encoding="utf-8"
    )
    variants = {}
    for r in built["metadata"]["renditions"]:
        src = Path(out_dir) / f"v{r['name'].rstrip('p')}" / "index.ipfs.m3u8"
        dst = playlists_dir / f"{safe}_{r['name']}.m3u8"
        shutil.copyfile(src, dst)
        variants[r["name"]] = str(dst)
    return {"master": str(master), "meta": str(meta), "variants": variants}
