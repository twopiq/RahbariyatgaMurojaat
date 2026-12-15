"""Mini App uchun veb-server (aiohttp): statik sahifa + JSON API.
Autentifikatsiya: Telegram initData (HMAC-SHA256, bot tokeni bilan) — har bir so'rovda tekshiriladi."""
import asyncio
import hashlib
import hmac
import html
import json
import logging
import time
from urllib.parse import parse_qsl

from aiohttp import web
from aiogram import Bot
from aiogram.exceptions import TelegramBadRequest, TelegramForbiddenError
from aiogram.types import InlineKeyboardButton, InlineKeyboardMarkup

from . import config, leader_admin, leaders, realtime
from .db import db
from .handlers import deliver_user_msg, lang_of, notify_admins
from .i18n import T, t
from .leaders import BY_ID, LEADERS

log = logging.getLogger(__name__)
TZ = "'+5 hours'"
STATUSES = ["student", "teacher", "staff", "applicant", "parent", "other"]
PHONE_RE = __import__("re").compile(r"^\+?\d[\d\s\-()]{8,16}$")


# ---------------------------------------------------------------- auth
def check_init_data(init_data: str, token: str, max_age: int = 86400 * 2) -> dict | None:
    try:
        pairs = dict(parse_qsl(init_data, keep_blank_values=True))
        got = pairs.pop("hash")
        check = "\n".join(f"{k}={v}" for k, v in sorted(pairs.items()))
        secret = hmac.new(b"WebAppData", token.encode(), hashlib.sha256).digest()
        if not hmac.compare_digest(hmac.new(secret, check.encode(), hashlib.sha256).hexdigest(), got):
            return None
        if time.time() - int(pairs.get("auth_date", 0)) > max_age:
            return None
        return json.loads(pairs["user"])
    except Exception:
        return None


def cors_headers(request: web.Request) -> dict:
    origin = request.headers.get("Origin", "").rstrip("/")
    if origin not in config.WEBAPP_CORS_ORIGINS:
        return {}
    return {"Access-Control-Allow-Origin": origin, "Vary": "Origin",
            "Access-Control-Allow-Headers": "Content-Type, X-Init-Data",
            "Access-Control-Allow-Methods": "GET, POST, PUT, OPTIONS", "Access-Control-Max-Age": "86400"}


@web.middleware
async def cors_mw(request: web.Request, handler):
    ok = bool(cors_headers(request))
    if ok and request.method == "OPTIONS":
        resp = web.Response(status=204)
    else:
        try:
            resp = await handler(request)
        except web.HTTPException as e:
            resp = e
    if ok and not resp.prepared:
        resp.headers.update(cors_headers(request))
    if isinstance(resp, web.HTTPException):
        raise resp
    return resp


@web.middleware
async def auth_mw(request: web.Request, handler):
    if request.method == "OPTIONS" or "/api/" not in request.path:
        return await handler(request)
    user = check_init_data(request.headers.get("X-Init-Data") or request.query.get("init", ""), config.BOT_TOKEN)
    if not user:
        return web.json_response({"error": "auth"}, status=401)
    request["uid"] = user["id"]
    request["tg_user"] = user
    return await handler(request)


def err(code: str, status: int = 400):
    return web.json_response({"error": code}, status=status)


# ---------------------------------------------------------------- yordamchilar
async def roles(uid: int) -> dict:
    return {"admin": uid in config.ADMIN_IDS, "leaders": await db.leader_of_chat(uid)}


def leader_json(l, lang: str) -> dict:
    return {"id": l.id, "name": l.name[lang], "post": l.post[lang], "group": l.group,
            "photo": f"/cards/{l.card}"}


async def can_see(uid: int, tk) -> str | None:
    """'user' | 'leader' | 'admin' | None  (test rejimida bir kishi ham user, ham rahbar bo'lishi mumkin)."""
    if tk["user_id"] == uid:
        return "user"
    if tk["leader_id"] in await db.leader_of_chat(uid):
        return "leader"
    if uid in config.ADMIN_IDS:
        return "admin"
    return None


def msg_json(r) -> dict:
    media = not r["text"]
    return {"id": r["id"], "from": r["sender"], "text": r["text"], "media": media, "created": r["created"]}


async def ticket_row(tk, uid: int, lang: str, view: str) -> dict:
    last = await db.one("SELECT text, sender, created FROM messages WHERE ticket_id=? ORDER BY id DESC LIMIT 1", tk["id"])
    ld = BY_ID.get(tk["leader_id"])
    return {"id": tk["id"], "closed": bool(tk["closed"]), "created": tk["created"],
            "leader": ld.post[lang] if ld else tk["leader_id"], "leader_name": ld.name[lang] if ld else "",
            "leader_id": tk["leader_id"], "name": tk["name"],
            "last": (last["text"] or "📎") if last else "", "last_from": last["sender"] if last else None,
            "last_at": last["created"] if last else tk["created"]}


# ---------------------------------------------------------------- API
async def api_bootstrap(request):
    uid = request["uid"]
    u = await db.user(uid)
    tg = request["tg_user"]
    lang = u["lang"] or (tg.get("language_code") or "uz")[:2]
    if lang not in T:
        lang = "uz"
    return web.json_response({
        "me": {"id": uid, "lang": lang, "has_lang": bool(u["lang"]), "full_name": u["full_name"] or "",
               "status": u["status"] or "", "phone": u["phone"] or "", "banned": bool(u["banned"]),
               "tg_name": " ".join(x for x in (tg.get("first_name"), tg.get("last_name")) if x)},
        "roles": await roles(uid),
        "statuses": {k: T[lang]["status"][k] for k in STATUSES},
        "leaders": [leader_json(l, lang) for l in LEADERS],
    })


async def api_profile(request):
    uid = request["uid"]
    d = await request.json()
    kw = {}
    if "lang" in d:
        if d["lang"] not in T:
            return err("lang")
        kw["lang"] = d["lang"]
    if "full_name" in d:
        n = " ".join(str(d["full_name"]).split())
        if len(n) < 3 or len(n) > 100:
            return err("name")
        kw["full_name"] = n
    if "status" in d:
        if d["status"] not in STATUSES:
            return err("status")
        kw["status"] = d["status"]
    if "phone" in d:
        p = str(d["phone"]).strip()
        if not PHONE_RE.match(p):
            return err("phone")
        kw["phone"] = "+" + "".join(c for c in p if c.isdigit())
    if kw:
        await db.set_user(uid, **kw)
    return web.json_response({"ok": True})


async def api_tickets(request):
    uid = request["uid"]
    box = request.query.get("box", "mine")
    lang = await lang_of(uid)
    if box == "mine":
        rows = await db.all("SELECT * FROM tickets WHERE user_id=? ORDER BY id DESC LIMIT 100", uid)
    else:
        ids = await db.leader_of_chat(uid)
        if uid in config.ADMIN_IDS and box == "all":
            rows = await db.all("SELECT * FROM tickets ORDER BY id DESC LIMIT 200")
        elif ids:
            rows = await db.all(f"SELECT * FROM tickets WHERE leader_id IN ({','.join('?' * len(ids))}) "
                                "ORDER BY id DESC LIMIT 200", *ids)
        else:
            rows = []
    out = [await ticket_row(r, uid, lang, box) for r in rows]
    out.sort(key=lambda x: x["last_at"], reverse=True)
    return web.json_response({"tickets": out})


async def api_ticket_create(request):
    uid = request["uid"]
    d = await request.json()
    lang = await lang_of(uid)
    u = await db.user(uid)
    if u["banned"]:
        return err("banned", 403)
    ld = BY_ID.get(d.get("leader"))
    text = (d.get("text") or "").strip()
    if not ld or not text:
        return err("empty")
    if len(text) > config.MAX_TEXT:
        return err("too_long")
    if not (u["full_name"] and u["status"] and u["phone"]):
        return err("profile")
    if await db.recent_count(uid) >= config.MAX_APPEALS_PER_HOUR:
        return err("ratelimit", 429)
    uname = request["tg_user"].get("username")
    tid = await db.new_ticket(uid, ld.id, u["full_name"], u["status"], u["phone"], uname)
    mid = await db.add_msg(tid, "user", None, None, text=text)
    bot: Bot = request.app["bot"]
    ok = await deliver_user_msg(bot, await db.one("SELECT * FROM messages WHERE id=?", mid))
    if not ok:
        await notify_admins(bot, f"⚠️ Murojaat #{tid} — <b>{html.escape(ld.name['uz'])}</b> hali botga ulanmagan "
                                 f"(yoki botni bloklagan). /leaders")
    return web.json_response({"id": tid, "delivered": ok})


async def api_ticket_get(request):
    uid = request["uid"]
    tk = await db.ticket(int(request.match_info["id"]))
    role = await can_see(uid, tk) if tk else None
    if not role:
        return err("forbidden", 403)
    after = int(request.query.get("after", 0) or 0)
    rows = await db.all("SELECT * FROM messages WHERE ticket_id=? AND id>? ORDER BY id", tk["id"], after)
    lang = await lang_of(uid)
    ld = BY_ID.get(tk["leader_id"])
    head = {"id": tk["id"], "closed": bool(tk["closed"]), "created": tk["created"], "role": role,
            "leader": ld.post[lang] if ld else "", "leader_name": ld.name[lang] if ld else "",
            "leader_photo": f"/cards/{ld.card}" if ld else None, "leader_id": tk["leader_id"]}
    # rahbar/admin murojaatchi ma'lumotini ko'radi; foydalanuvchi o'zini
    head["appellant"] = {"name": tk["name"], "status": T[lang]["status"].get(tk["status"], ""), "phone": tk["phone"],
                         "username": tk["username"]} if role != "user" or tk["user_id"] == uid else None
    # test rejimi: o'ziga yozgan bo'lsa ikkala tomon ham bo'lishi mumkin
    head["can_write"] = (role in ("user", "leader")) and not tk["closed"]
    head["also_leader"] = tk["user_id"] == uid and tk["leader_id"] in await db.leader_of_chat(uid)
    return web.json_response({"ticket": head, "messages": [msg_json(r) for r in rows]})


async def deliver_leader_text(bot: Bot, tk, text: str) -> bool:
    lang = await lang_of(tk["user_id"])
    ld = BY_ID[tk["leader_id"]]
    kb = None if tk["closed"] else InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(
        text=t(lang, "reply_btn"), callback_data=f"UR:{tk['id']}")]])
    head = t(lang, "leader_answer", id=tk["id"], who=html.escape(ld.short[lang]))
    try:
        m = await bot.send_message(tk["user_id"], head + "\n\n" + html.escape(text), reply_markup=kb)
        await db.map_msg(tk["user_id"], m.message_id, tk["id"])
        return True
    except (TelegramForbiddenError, TelegramBadRequest) as e:
        log.error("Foydalanuvchiga yetkazib bo'lmadi (ticket %s): %s", tk["id"], e)
        return False


async def api_msg_send(request):
    uid = request["uid"]
    tk = await db.ticket(int(request.match_info["id"]))
    role = await can_see(uid, tk) if tk else None
    d = await request.json()
    text = (d.get("text") or "").strip()
    if role not in ("user", "leader"):
        return err("forbidden", 403)
    if not text:
        return err("empty")
    if len(text) > config.MAX_TEXT:
        return err("too_long")
    if tk["closed"]:
        return err("closed", 409)
    as_ = d.get("as")
    if as_ == "user" and tk["user_id"] == uid:
        role = "user"
    elif as_ == "leader" and tk["leader_id"] in await db.leader_of_chat(uid):
        role = "leader"
    bot: Bot = request.app["bot"]
    if role == "user":
        mid = await db.add_msg(tk["id"], "user", None, None, text=text)
        ok = await deliver_user_msg(bot, await db.one("SELECT * FROM messages WHERE id=?", mid))
    else:
        ok = await deliver_leader_text(bot, tk, text)
        await db.add_msg(tk["id"], "leader", None, None, delivered=int(ok), text=text)
    return web.json_response({"ok": True, "delivered": ok})


async def api_close(request):
    uid = request["uid"]
    tk = await db.ticket(int(request.match_info["id"]))
    if not tk or tk["leader_id"] not in await db.leader_of_chat(uid):
        return err("forbidden", 403)
    await db.run("UPDATE tickets SET closed=1 WHERE id=?", tk["id"])
    realtime.notify(tk["id"])
    lang = await lang_of(tk["user_id"])
    try:
        await request.app["bot"].send_message(tk["user_id"], t(lang, "ticket_closed_user", id=tk["id"]))
    except (TelegramForbiddenError, TelegramBadRequest):
        pass
    return web.json_response({"ok": True})


async def api_stream(request):
    """Server-Sent Events: murojaatda o'zgarish bo'lsa 'msg' hodisasi yuboriladi (klient yangi xabarlarni so'rab oladi)."""
    tk = await db.ticket(int(request.match_info["id"]))
    if not tk or not await can_see(request["uid"], tk):
        return err("forbidden", 403)
    resp = web.StreamResponse(headers={"Content-Type": "text/event-stream", "Cache-Control": "no-cache, no-transform",
                                       "X-Accel-Buffering": "no", "Connection": "keep-alive", **cors_headers(request)})
    await resp.prepare(request)
    q = realtime.subscribe(tk["id"])
    try:
        await resp.write(b"retry: 2000\n\nevent: hello\ndata: 1\n\n")
        while True:
            try:
                await asyncio.wait_for(q.get(), 15)
                while not q.empty():
                    q.get_nowait()
                await resp.write(b"event: msg\ndata: 1\n\n")
            except asyncio.TimeoutError:
                await resp.write(b": ping\n\n")      # ulanish uzilmasligi uchun
    except (ConnectionResetError, asyncio.CancelledError):
        pass
    finally:
        realtime.unsubscribe(tk["id"], q)
    return resp


def admin_only(request):
    if request["uid"] not in config.ADMIN_IDS:
        raise web.HTTPForbidden(text=json.dumps({"error": "forbidden"}), content_type="application/json")


async def api_leader_get(request):
    admin_only(request)
    l = leaders.BY_ID.get(request.match_info["id"])
    if not l:
        return err("leader", 404)
    return web.json_response({"id": l.id, "name": l.name, "post": l.post, "photo": f"/cards/{l.card}"})


async def api_leader_put(request):
    admin_only(request)
    d = await request.json()
    try:
        await leader_admin.update_texts(request.match_info["id"], d.get("name"), d.get("post"))
    except leader_admin.EditError as e:
        return err(f"bad_{e}")
    return web.json_response({"ok": True})


async def api_leader_photo(request):
    admin_only(request)
    try:
        name = await leader_admin.set_photo(request.match_info["id"], await request.read())
    except leader_admin.EditError as e:
        return err(f"bad_{e}")
    return web.json_response({"ok": True, "photo": f"/cards/{name}"})


async def card_file(request):
    path = leaders.card_path(request.match_info["name"])
    if not path.exists():
        raise web.HTTPNotFound()
    return web.FileResponse(path, headers={"Cache-Control": "no-cache"})


async def api_archive(request):
    """Yil -> oy -> kun -> murojaatlar. Admin hammasini, rahbar o'zinikini ko'radi."""
    uid = request["uid"]
    if uid in config.ADMIN_IDS:
        w, a = "1=1", []
    else:
        ids = await db.leader_of_chat(uid)
        if not ids:
            return err("forbidden", 403)
        w, a = f"leader_id IN ({','.join('?' * len(ids))})", list(ids)
    q = request.query
    y, m, d = q.get("y"), q.get("m"), q.get("d")
    local = f"datetime(created, {TZ})"
    if not y:
        rows = await db.all(f"SELECT strftime('%Y', {local}) k, COUNT(*) n FROM tickets WHERE {w} GROUP BY k ORDER BY k DESC", *a)
        return web.json_response({"level": "years", "items": [{"k": r["k"], "n": r["n"]} for r in rows]})
    if not m:
        rows = await db.all(f"SELECT strftime('%m', {local}) k, COUNT(*) n FROM tickets WHERE {w} AND strftime('%Y', {local})=? "
                            "GROUP BY k ORDER BY k DESC", *a, y)
        return web.json_response({"level": "months", "items": [{"k": r["k"], "n": r["n"]} for r in rows]})
    if not d:
        rows = await db.all(f"SELECT strftime('%d', {local}) k, COUNT(*) n FROM tickets WHERE {w} AND strftime('%Y-%m', {local})=? "
                            "GROUP BY k ORDER BY k DESC", *a, f"{y}-{m}")
        return web.json_response({"level": "days", "items": [{"k": r["k"], "n": r["n"]} for r in rows]})
    lang = await lang_of(uid)
    rows = await db.all(f"SELECT * FROM tickets WHERE {w} AND strftime('%Y-%m-%d', {local})=? ORDER BY id DESC", *a, f"{y}-{m}-{d}")
    return web.json_response({"level": "tickets", "tickets": [await ticket_row(r, uid, lang, "archive") for r in rows]})


# ---------------------------------------------------------------- statik
async def index(request):
    return web.FileResponse(config.WEBAPP_DIR / "index.html", headers={"Cache-Control": "no-cache"})


def make_app(bot: Bot) -> web.Application:
    app = web.Application(middlewares=[cors_mw, auth_mw], client_max_size=leader_admin.MAX_PHOTO + 1024)
    app["bot"] = bot
    r = app.router
    r.add_get("/", index)
    r.add_get("/health", lambda _: web.Response(text="ok"))
    r.add_get("/cards/{name}", card_file)
    r.add_get("/api/bootstrap", api_bootstrap)
    r.add_post("/api/profile", api_profile)
    r.add_get("/api/tickets", api_tickets)
    r.add_post("/api/tickets", api_ticket_create)
    r.add_get("/api/tickets/{id:\\d+}", api_ticket_get)
    r.add_post("/api/tickets/{id:\\d+}/messages", api_msg_send)
    r.add_post("/api/tickets/{id:\\d+}/close", api_close)
    r.add_get("/api/tickets/{id:\\d+}/stream", api_stream)
    r.add_get("/api/admin/leaders/{id}", api_leader_get)
    r.add_put("/api/admin/leaders/{id}", api_leader_put)
    r.add_post("/api/admin/leaders/{id}/photo", api_leader_photo)
    r.add_get("/api/archive", api_archive)
    return app


async def start_web(bot: Bot) -> web.AppRunner:
    runner = web.AppRunner(make_app(bot))
    await runner.setup()
    try:
        ctx = None
        if config.WEBAPP_SSL_CERT and config.WEBAPP_SSL_KEY:
            import ssl
            ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
            ctx.load_cert_chain(config.WEBAPP_SSL_CERT, config.WEBAPP_SSL_KEY)
        await web.TCPSite(runner, config.WEBAPP_HOST, config.WEBAPP_PORT, ssl_context=ctx).start()
    except (OSError, __import__("ssl").SSLError) as e:
        await runner.cleanup()
        raise SystemExit(f"❌ {config.WEBAPP_PORT}-port ochilmadi ({getattr(e, 'strerror', None) or e}). Port band bo'lishi yoki SSL fayllari noto'g'ri bo'lishi mumkin.\n"
                         f"   Eskisini yoping, yoki .env da WEBAPP_PORT ni o'zgartiring (tunnelni ham shu portga yo'naltiring).")
    log.info("Mini App serveri: %s:%s (URL: %s)", config.WEBAPP_HOST, config.WEBAPP_PORT, config.WEBAPP_URL)
    return runner
