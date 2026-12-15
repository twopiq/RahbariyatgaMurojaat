"""Adminlar rahbar ma'lumotlarini (ism, lavozim, rasm) o'zgartiradi. Bot buyruqlari va Mini App shu funksiyalardan foydalanadi."""
import time

from . import config, imaging, leaders
from .db import db

LANGS = ("uz", "ru", "en")
MAX_PHOTO = 8 * 1024 * 1024


class EditError(ValueError):
    pass


async def _upsert(leader_id: str, **cols):
    if leader_id not in leaders.BY_ID or leader_id == "test":
        raise EditError("leader")
    await db.run("INSERT OR IGNORE INTO leader_overrides(leader_id) VALUES(?)", leader_id)
    sets = ", ".join(f"{k}=?" for k in cols)
    await db.run(f"UPDATE leader_overrides SET {sets} WHERE leader_id=?", *cols.values(), leader_id)
    leaders.apply_override(await db.one("SELECT * FROM leader_overrides WHERE leader_id=?", leader_id))


def clean(v, what: str) -> str:
    v = " ".join(str(v or "").split())
    if not 2 <= len(v) <= 200:
        raise EditError(what)
    return v


async def update_texts(leader_id: str, name: dict | None = None, post: dict | None = None):
    cols = {}
    for key, d in (("name", name), ("post", post)):
        for lang, v in (d or {}).items():
            if lang in LANGS and v is not None and str(v).strip():
                cols[f"{key}_{lang}"] = clean(v, f"{key}_{lang}")
    if cols:
        await _upsert(leader_id, **cols)


def sniff(data: bytes) -> str | None:
    if data[:3] == b"\xff\xd8\xff":
        return "jpg"
    if data[:8] == b"\x89PNG\r\n\x1a\n":
        return "png"
    if data[:4] == b"RIFF" and data[8:12] == b"WEBP":
        return "webp"
    return None


async def set_photo(leader_id: str, data: bytes) -> str:
    if len(data) > MAX_PHOTO:
        raise EditError("too_big")
    if not sniff(data):
        raise EditError("format")
    if leader_id not in leaders.BY_ID or leader_id == "test":
        raise EditError("leader")
    try:
        data = imaging.normalize(data)          # 4:5, JPEG, toza sifat
    except Exception:
        raise EditError("format")
    config.PHOTOS_DIR.mkdir(parents=True, exist_ok=True)
    name = f"{leader_id}-{int(time.time())}.jpg"
    (config.PHOTOS_DIR / name).write_bytes(data)
    old = leaders.BY_ID[leader_id].card
    await _upsert(leader_id, card=name)
    if (config.PHOTOS_DIR / old).exists() and old != name:      # eski yuklangan rasmni tozalash
        (config.PHOTOS_DIR / old).unlink(missing_ok=True)
    return name
