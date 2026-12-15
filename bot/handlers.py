import asyncio
import html
import logging
import re

from aiogram import Bot, F, Router
from aiogram.exceptions import TelegramBadRequest, TelegramForbiddenError
from aiogram.filters import Command, CommandObject, CommandStart
from aiogram.fsm.context import FSMContext
from aiogram.fsm.state import State, StatesGroup
from aiogram.types import (CallbackQuery, FSInputFile, InlineKeyboardButton, InlineKeyboardMarkup,
                           KeyboardButton, Message, ReplyKeyboardMarkup, ReplyKeyboardRemove, WebAppInfo)

from . import config
from . import leader_admin, realtime
from .db import db
from .i18n import LANGS, T, all_variants, t
from .leaders import BY_ID, LEADERS, card_path

log = logging.getLogger(__name__)
router = Router()
router.message.filter(F.chat.type == "private")
router.callback_query.filter(F.message.chat.type == "private")

CONTENT = (F.text | F.photo | F.document | F.video | F.voice | F.audio | F.video_note)
_card_cache: dict[str, str] = {}


_ALBUMS: dict[tuple, dict] = {}
ALBUM_IDLE = 2.5     # shuncha soniya yangi rasm kelmasa, albom tugagan hisoblanadi
ALBUM_MAX = 25       # eng ko'pi bilan kutish (soniya)


async def album_ids(m: Message):
    """Albom (bir nechta rasm) bitta murojaat bo'lishi uchun: birinchi xabar yangi rasmlar kelishi to'xtaguncha kutadi.
    Albom a'zolari (ikkinchi, uchinchi...) uchun None qaytadi — ularni e'tiborsiz qoldirish kerak."""
    if not m.media_group_id:
        return [m.message_id]
    key = (m.chat.id, m.media_group_id)
    now = asyncio.get_event_loop().time
    if key in _ALBUMS:
        _ALBUMS[key]["ids"].append(m.message_id)
        _ALBUMS[key]["last"] = now()
        return None
    st = _ALBUMS[key] = {"ids": [m.message_id], "last": now()}
    start = now()
    while now() - st["last"] < ALBUM_IDLE and now() - start < ALBUM_MAX:
        await asyncio.sleep(0.3)
    _ALBUMS.pop(key, None)
    return sorted(st["ids"])


def ids_str(ids: list[int]) -> str | None:
    return ",".join(map(str, ids)) if len(ids) > 1 else None


class Form(StatesGroup):
    name = State()
    status = State()
    phone = State()
    text = State()
    confirm = State()


class Reply(StatesGroup):
    user = State()
    leader = State()


# ------------------------------------------------------------------ helpers
async def lang_of(uid: int) -> str:
    u = await db.user(uid)
    return u["lang"] or "uz"


def initials(full: str) -> str:
    p = full.split()
    return f"{p[0]} " + ".".join(x[0] for x in p[1:3]) + "." if len(p) > 1 else full


def menu_kb(lang: str) -> ReplyKeyboardMarkup:
    b = lambda k: KeyboardButton(text=t(lang, k))
    rows = [[b("m_new")], [b("m_my"), b("m_profile")], [b("m_lang"), b("m_about")]]
    if config.WEBAPP_URL:     # Mini App: bot ichida oyna
        rows.insert(0, [b("m_app")])
    return ReplyKeyboardMarkup(keyboard=rows, resize_keyboard=True)


def leaders_text(lang: str, head: str, items=None) -> str:
    """Ro'yxat matni: har bir rahbar — to'liq lavozim va to'liq ism."""
    lines = [f"{n}. <b>{html.escape(l.post[lang])}</b>\n    {html.escape(l.name[lang])}"
             for n, l in enumerate(items or LEADERS, 1)]
    return head + "\n\n" + "\n\n".join(lines)


def leaders_kb(lang: str, items=None, page: int = 0) -> InlineKeyboardMarkup:
    """Raqamli tugmalar (matndagi ro'yxatga mos); hammasi bitta ro'yxatda."""
    btns = [InlineKeyboardButton(text=str(n), callback_data=f"L:{l.id}") for n, l in enumerate(items or LEADERS, 1)]
    return InlineKeyboardMarkup(inline_keyboard=[btns[i:i + 5] for i in range(0, len(btns), 5)])


def lang_kb() -> InlineKeyboardMarkup:
    return InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(text=v, callback_data=f"lang:{k}")] for k, v in LANGS.items()])


def cancel_kb(lang: str) -> InlineKeyboardMarkup:
    return InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(text=t(lang, "cancel"), callback_data="cancel")]])


async def send_card(bot: Bot, chat_id: int, leader, lang: str, kb):
    caption = f"<b>{html.escape(leader.name[lang])}</b>\n{html.escape(leader.post[lang])}"
    photo = _card_cache.get(leader.card) or FSInputFile(card_path(leader.card))
    await wipe(bot, chat_id)
    m = await bot.send_photo(chat_id, photo, caption=caption, reply_markup=kb)
    track(chat_id, m.message_id)
    _card_cache[leader.card] = m.photo[-1].file_id


def user_label(u_row, lang) -> str:
    return f"{html.escape(u_row['full_name'])}, {t(lang, 'status')[u_row['status']]}, {html.escape(u_row['phone'])}"


# --- chatni toza saqlash: vaqtinchalik (ekran) xabarlar keyingi harakatda o'chiriladi
EPH: dict[int, list[int]] = {}


def track(chat_id: int, message_id: int):
    EPH.setdefault(chat_id, []).append(message_id)


def eat(m: Message):
    """Foydalanuvchining xizmat xabarini (menyu tugmasi, ism, telefon...) ham o'chirish uchun belgilash."""
    track(m.chat.id, m.message_id)


async def wipe(bot: Bot, chat_id: int):
    for mid in EPH.pop(chat_id, []):
        try:
            await bot.delete_message(chat_id, mid)
        except Exception:
            pass


async def scr(msg: Message, text: str, **kw) -> Message:
    """Yangi 'ekran': oldingilarini o'chiradi, yangisini yuboradi va belgilab qo'yadi."""
    await wipe(msg.bot, msg.chat.id)
    m = await msg.answer(text, **kw)
    track(msg.chat.id, m.message_id)
    return m


async def done(msg: Message, text: str, **kw) -> Message:
    """Doimiy xabar: ekranlarni tozalaydi, o'zi qoladi."""
    await wipe(msg.bot, msg.chat.id)
    return await msg.answer(text, **kw)


async def bot_username(bot: Bot) -> str:
    return config.BOT_USERNAME or (await bot.me()).username


# ------------------------------------------------------------------ delivery
def leader_kb(tid: int, closed=False):
    rows = [[InlineKeyboardButton(text="↩️ Javob berish", callback_data=f"LR:{tid}")]]
    if not closed:
        rows[0].append(InlineKeyboardButton(text="✅ Yopish", callback_data=f"LC:{tid}"))
    return InlineKeyboardMarkup(inline_keyboard=rows)


async def deliver_user_msg(bot: Bot, msg_row) -> bool:
    """Foydalanuvchi xabarini rahbarga yetkazish. False -> rahbar ulanmagan / xato."""
    tk = await db.ticket(msg_row["ticket_id"])
    tg = await db.leader_tg(tk["leader_id"])
    if not tg:
        return False
    ld = BY_ID[tk["leader_id"]]
    first = (await db.one("SELECT MIN(id) m FROM messages WHERE ticket_id=?", tk["id"]))["m"] == msg_row["id"]
    if first:
        uname = f"@{tk['username']}" if tk["username"] else "—"
        head = (f"📨 <b>Yangi murojaat #{tk['id']}</b>\n"
                f"🎯 {html.escape(ld.post['uz'])}\n\n"
                f"👤 <b>{html.escape(tk['name'])}</b>\n🏷 {T['uz']['status'][tk['status']]}\n"
                f"📞 {html.escape(tk['phone'])}\n🔗 {uname} · <a href=\"tg://user?id={tk['user_id']}\">profil</a>")
    else:
        head = f"💬 <b>#{tk['id']}</b> · {html.escape(tk['name'])}:"
    kb = leader_kb(tk["id"], bool(tk["closed"]))
    try:
        if msg_row["text"]:      # matnli murojaat: bitta xabar, tugmalar shu xabarning o'zida
            sent = [await bot.send_message(tg, head + "\n\n" + html.escape(msg_row["text"]), reply_markup=kb)]
        elif msg_row["ids"]:     # albom: tugmalar sarlavhada, ostida barcha rasmlar
            h = await bot.send_message(tg, head, reply_markup=kb)
            cs = await bot.copy_messages(tg, msg_row["src_chat"], [int(x) for x in msg_row["ids"].split(",")])
            sent = [h, *cs]
        else:                    # rasm/fayl/ovoz: sarlavha + nusxa (tugmalar nusxada)
            h = await bot.send_message(tg, head)
            c = await bot.copy_message(tg, msg_row["src_chat"], msg_row["src_msg"], reply_markup=kb)
            sent = [h, c]
        for m in sent:
            await db.map_msg(tg, m.message_id, tk["id"])
        await db.run("UPDATE messages SET delivered=1 WHERE id=?", msg_row["id"])
        return True
    except (TelegramForbiddenError, TelegramBadRequest) as e:
        log.error("Rahbarga yetkazib bo'lmadi (ticket %s, leader %s -> tg %s): %s", tk["id"], tk["leader_id"], tg, e)
        return False


async def flush_pending(bot: Bot, leader_id: str):
    rows = await db.all("""SELECT m.* FROM messages m JOIN tickets t ON t.id=m.ticket_id
                           WHERE t.leader_id=? AND m.sender='user' AND m.delivered=0 ORDER BY m.id""", leader_id)
    ok = 0
    for r in rows:
        ok += bool(await deliver_user_msg(bot, r))
    return ok, len(rows)


async def notify_admins(bot: Bot, text: str):
    for a in config.ADMIN_IDS:
        try:
            await bot.send_message(a, text)
        except Exception:
            pass


async def deliver_leader_msg(bot: Bot, tk, src: Message, ids: list[int] | None = None) -> bool:
    lang = await lang_of(tk["user_id"])
    ld = BY_ID[tk["leader_id"]]
    ids = ids or [src.message_id]
    kb = None if tk["closed"] else InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(
        text=t(lang, "reply_btn"), callback_data=f"UR:{tk['id']}")]])
    head = t(lang, "leader_answer", id=tk["id"], who=html.escape(ld.short[lang]))
    try:
        if len(ids) > 1:
            h = await bot.send_message(tk["user_id"], head, reply_markup=kb)
            sent = [h, *await bot.copy_messages(tk["user_id"], src.chat.id, ids)]
        else:
            h = await bot.send_message(tk["user_id"], head)
            sent = [h, await bot.copy_message(tk["user_id"], src.chat.id, src.message_id, reply_markup=kb)]
        for m in sent:
            await db.map_msg(tk["user_id"], m.message_id, tk["id"])
        await db.add_msg(tk["id"], "leader", src.chat.id, src.message_id, delivered=1, text=src.text, ids=ids_str(ids))
        return True
    except (TelegramForbiddenError, TelegramBadRequest) as e:
        log.error("Foydalanuvchiga yetkazib bo'lmadi (ticket %s): %s", tk["id"], e)
        return False


# ------------------------------------------------------------------ start / language / menu
@router.message(CommandStart(deep_link=True))
async def start_deeplink(m: Message, command: CommandObject, state: FSMContext, bot: Bot):
    arg = command.args or ""
    if arg.startswith("lead_"):
        row = await db.one("SELECT leader_id FROM leader_accounts WHERE code=?", arg[5:])
        if not row:
            return await m.answer("❌ Havola yaroqsiz yoki eskirgan.")
        await db.run("UPDATE leader_accounts SET tg_id=? WHERE leader_id=?", m.from_user.id, row["leader_id"])
        ld = BY_ID[row["leader_id"]]
        await m.answer(f"✅ Siz <b>{html.escape(ld.name['uz'])}</b> ({html.escape(ld.post['uz'])}) sifatida ulandingiz.\n"
                       "Endi sizga yo'llangan murojaatlar shu yerga keladi. Murojaat ostidagi «↩️ Javob berish» tugmasini "
                       "yoki xabarga reply qilib javob yozing.")
        ok, total = await flush_pending(bot, row["leader_id"])
        if total:
            await m.answer(f"📬 Kutilayotgan murojaatlar: {ok}/{total} ta yetkazildi.")
        return
    await start(m, state)


@router.message(CommandStart())
async def start(m: Message, state: FSMContext):
    eat(m)
    await state.clear()
    u = await db.user(m.from_user.id)
    if not u["lang"]:
        return await scr(m, T["uz"]["choose_lang"], reply_markup=lang_kb())
    await scr(m, t(u["lang"], "welcome"), reply_markup=menu_kb(u["lang"]))


@router.callback_query(F.data.startswith("lang:"))
async def set_lang(c: CallbackQuery):
    lang = c.data[5:]
    await db.set_user(c.from_user.id, lang=lang)
    await scr(c.message, t(lang, "welcome"), reply_markup=menu_kb(lang))
    await c.answer(t(lang, "lang_set"))


@router.message(F.text.in_(all_variants("m_lang")))
async def change_lang(m: Message, state: FSMContext):
    eat(m)
    await state.clear()
    await scr(m, T["uz"]["choose_lang"], reply_markup=lang_kb())


@router.message(F.text.in_(all_variants("m_about")))
async def about(m: Message, state: FSMContext):
    eat(m)
    await state.clear()
    await scr(m, t(await lang_of(m.from_user.id), "about"))


@router.message(Command("cancel"))
@router.callback_query(F.data == "cancel")
async def cancel(e: Message | CallbackQuery, state: FSMContext):
    await state.clear()
    lang = await lang_of(e.from_user.id)
    msg = e.message if isinstance(e, CallbackQuery) else e
    if isinstance(e, CallbackQuery):
        await e.answer()
    else:
        eat(e)
    await scr(msg, t(lang, "cancelled"), reply_markup=menu_kb(lang))


# ------------------------------------------------------------------ choose leader
@router.message(F.text.in_(all_variants("m_app")))
async def open_app(m: Message, state: FSMContext):
    """Klaviatura tugmasi Mini App'ga initData bermaydi, shuning uchun ilova inline tugma orqali ochiladi."""
    await state.clear()
    eat(m)
    lang = await lang_of(m.from_user.id)
    if not config.WEBAPP_URL:
        return await scr(m, t(lang, "app_off"))
    kb = InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(
        text=t(lang, "app_btn"), web_app=WebAppInfo(url=config.WEBAPP_URL))]])
    await scr(m, t(lang, "app_text"), reply_markup=kb)


@router.message(F.text.in_(all_variants("m_new")))
@router.callback_query(F.data == "pick")
async def pick(e: Message | CallbackQuery, state: FSMContext):
    await state.clear()
    lang = await lang_of(e.from_user.id)
    msg = e.message if isinstance(e, CallbackQuery) else e
    if isinstance(e, CallbackQuery):
        await e.answer()
    else:
        eat(e)
    u = await db.user(e.from_user.id)
    if u["banned"]:
        return await scr(msg, t(lang, "banned"))
    await scr(msg, leaders_text(lang, t(lang, "pick")), reply_markup=leaders_kb(lang))


@router.callback_query(F.data == "noop")
async def noop(c: CallbackQuery):
    await c.answer()


@router.callback_query(F.data.startswith("P:"))
async def page_cb(c: CallbackQuery):
    lang = await lang_of(c.from_user.id)
    kb = leaders_kb(lang, page=int(c.data[2:]))
    await c.answer()
    if c.message.text:           # ro'yxat xabarining o'zini almashtirish
        try:
            return await c.message.edit_text(leaders_text(lang, t(lang, "pick")), reply_markup=kb)
        except TelegramBadRequest:
            return
    await scr(c.message, leaders_text(lang, t(lang, "pick")), reply_markup=kb)   # kartadan qaytilganda


@router.callback_query(F.data.startswith("L:"))
async def leader_card(c: CallbackQuery, bot: Bot):
    lang = await lang_of(c.from_user.id)
    parts = c.data.split(":")
    ld = BY_ID.get(parts[1])
    page = parts[2] if len(parts) > 2 else "0"
    if not ld:
        return await c.answer()
    kb = InlineKeyboardMarkup(inline_keyboard=[
        [InlineKeyboardButton(text=t(lang, "write"), callback_data=f"W:{ld.id}")],
        [InlineKeyboardButton(text=t(lang, "back"), callback_data="P:0")]])
    await c.answer()
    await send_card(bot, c.message.chat.id, ld, lang, kb)


# ------------------------------------------------------------------ appeal form
async def ask_next(msg: Message, state: FSMContext, lang: str, uid: int):
    """Profil to'liq bo'lsa -> matn, aks holda ism."""
    u = await db.user(uid)
    data = await state.get_data()
    if u["full_name"] and u["status"] and u["phone"] and not data.get("profile_only"):
        await state.set_state(Form.text)
        return await scr(msg, t(lang, "using_profile", name=html.escape(u["full_name"]),
                                  status=t(lang, "status")[u["status"]], phone=html.escape(u["phone"]))
                                + t(lang, "ask_text"), reply_markup=cancel_kb(lang))
    await state.set_state(Form.name)
    await scr(msg, t(lang, "ask_name"), reply_markup=cancel_kb(lang))


@router.callback_query(F.data.startswith("W:"))
async def write_start(c: CallbackQuery, state: FSMContext):
    lang = await lang_of(c.from_user.id)
    u = await db.user(c.from_user.id)
    await c.answer()
    if u["banned"]:
        return await scr(c.message, t(lang, "banned"))
    await state.clear()
    await state.update_data(leader=c.data[2:])
    await ask_next(c.message, state, lang, c.from_user.id)


@router.message(Form.name, F.text)
async def f_name(m: Message, state: FSMContext):
    eat(m)
    lang = await lang_of(m.from_user.id)
    name = " ".join(m.text.split())
    if not 3 <= len(name) <= 80:
        return await scr(m, t(lang, "ask_name"))
    await state.update_data(name=name)
    await state.set_state(Form.status)
    kb = InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(text=v, callback_data=f"S:{k}")]
                                               for k, v in t(lang, "status").items()])
    await scr(m, t(lang, "ask_status"), reply_markup=kb)


@router.callback_query(Form.status, F.data.startswith("S:"))
async def f_status(c: CallbackQuery, state: FSMContext):
    lang = await lang_of(c.from_user.id)
    await state.update_data(status=c.data[2:])
    await state.set_state(Form.phone)
    await c.answer()
    kb = ReplyKeyboardMarkup(keyboard=[[KeyboardButton(text=t(lang, "send_phone"), request_contact=True)]],
                             resize_keyboard=True, one_time_keyboard=True)
    await scr(c.message, t(lang, "ask_phone"), reply_markup=kb)


@router.message(Form.phone, F.contact | F.text)
async def f_phone(m: Message, state: FSMContext):
    eat(m)
    lang = await lang_of(m.from_user.id)
    raw = m.contact.phone_number if m.contact else m.text
    if m.contact and m.contact.user_id and m.contact.user_id != m.from_user.id:
        return await scr(m, t(lang, "bad_phone"))
    digits = re.sub(r"\D", "", raw or "")
    if not (9 <= len(digits) <= 15) or not re.fullmatch(r"\+?[\d\s\-()]+", (raw or "").strip()):
        return await scr(m, t(lang, "bad_phone"))
    phone = "+" + digits if len(digits) > 9 else "+998" + digits
    d = await state.get_data()
    await db.set_user(m.from_user.id, full_name=d["name"], status=d["status"], phone=phone)
    await scr(m, "👌", reply_markup=ReplyKeyboardRemove())
    if d.get("profile_only"):
        await state.clear()
        return await show_profile(m, lang)
    await state.set_state(Form.text)
    await scr(m, t(lang, "ask_text"), reply_markup=cancel_kb(lang))


@router.message(Form.text, CONTENT)
async def f_text(m: Message, state: FSMContext):
    lang = await lang_of(m.from_user.id)
    ids = await album_ids(m)
    if ids is None:          # albomning qolgan rasmlari — bitta tasdiqlash oynasi yetarli
        return
    if m.text and len(m.text) > config.MAX_TEXT:
        return await scr(m, t(lang, "too_long", n=config.MAX_TEXT))
    if (m.caption or "") and len(m.caption) > 1000:
        return await scr(m, t(lang, "too_long", n=1000))
    d = await state.get_data()
    u = await db.user(m.from_user.id)
    ld = BY_ID[d["leader"]]
    await state.update_data(src_chat=m.chat.id, src_msg=ids[0], src_ids=ids, src_gid=m.media_group_id, src_text=m.text)
    await state.set_state(Form.confirm)
    kw = dict(to=html.escape(f"{ld.short[lang]} — {ld.name[lang]}"), name=html.escape(u["full_name"]),
              status=t(lang, "status")[u["status"]], phone=html.escape(u["phone"]))
    body = t(lang, "confirm", text=html.escape(m.text), **kw) if m.text else t(lang, "confirm_media", **kw)
    kb = InlineKeyboardMarkup(inline_keyboard=[
        [InlineKeyboardButton(text=t(lang, "send"), callback_data="go")],
        [InlineKeyboardButton(text=t(lang, "edit_text"), callback_data="rewrite")],
        [InlineKeyboardButton(text=t(lang, "cancel"), callback_data="cancel")]])
    await scr(m, body, reply_markup=kb)


@router.message(Form.confirm, CONTENT)
async def late_album_photo(m: Message, state: FSMContext):
    """Albomning kech kelgan rasmi (tasdiqlash oynasi chiqqandan keyin) — murojaatga qo'shiladi."""
    d = await state.get_data()
    if m.media_group_id and m.media_group_id == d.get("src_gid"):
        await state.update_data(src_ids=sorted(set(d["src_ids"]) | {m.message_id}))


@router.callback_query(Form.confirm, F.data == "rewrite")
async def rewrite(c: CallbackQuery, state: FSMContext):
    lang = await lang_of(c.from_user.id)
    await state.set_state(Form.text)
    await c.answer()
    await scr(c.message, t(lang, "ask_text"), reply_markup=cancel_kb(lang))


@router.callback_query(Form.confirm, F.data == "go")
async def go(c: CallbackQuery, state: FSMContext, bot: Bot):
    uid = c.from_user.id
    lang = await lang_of(uid)
    d = await state.get_data()
    await state.clear()
    await c.answer()
    await wipe(bot, c.message.chat.id)
    u = await db.user(uid)
    if u["banned"]:
        return await c.message.answer(t(lang, "banned"))
    if await db.recent_count(uid) >= config.MAX_APPEALS_PER_HOUR:
        return await c.message.answer(t(lang, "ratelimit", n=config.MAX_APPEALS_PER_HOUR), reply_markup=menu_kb(lang))
    tid = await db.new_ticket(uid, d["leader"], u["full_name"], u["status"], u["phone"], c.from_user.username)
    mid = await db.add_msg(tid, "user", d["src_chat"], d["src_msg"], text=d.get("src_text"), ids=ids_str(d.get("src_ids") or []))
    ok = await deliver_user_msg(bot, await db.one("SELECT * FROM messages WHERE id=?", mid))
    if ok:
        await c.message.answer(t(lang, "sent", id=tid), reply_markup=menu_kb(lang))
    else:
        await c.message.answer(t(lang, "sent_pending", id=tid), reply_markup=menu_kb(lang))
        ld = BY_ID[d["leader"]]
        await notify_admins(bot, f"⚠️ Murojaat #{tid} — <b>{html.escape(ld.name['uz'])}</b> hali botga ulanmagan "
                                 f"(yoki botni bloklagan). /leaders")


# ------------------------------------------------------------------ my appeals / profile
@router.message(F.text.in_(all_variants("m_my")))
async def my_appeals(m: Message, state: FSMContext):
    eat(m)
    await state.clear()
    lang = await lang_of(m.from_user.id)
    rows = await db.all("SELECT * FROM tickets WHERE user_id=? ORDER BY id DESC LIMIT 10", m.from_user.id)
    if not rows:
        return await scr(m, t(lang, "no_appeals"))
    kb = InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(
        text=f"#{r['id']} · {BY_ID[r['leader_id']].short[lang]} · {'⚪️' if r['closed'] else '🟢'}",
        callback_data=f"T:{r['id']}")] for r in rows])
    await scr(m, t(lang, "my_title"), reply_markup=kb)


@router.callback_query(F.data.startswith("T:"))
async def ticket_view(c: CallbackQuery):
    lang = await lang_of(c.from_user.id)
    tk = await db.ticket(int(c.data[2:]))
    await c.answer()
    if not tk or tk["user_id"] != c.from_user.id:
        return
    kb = None if tk["closed"] else InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(
        text=t(lang, "reply_btn"), callback_data=f"UR:{tk['id']}")]])
    await scr(c.message, t(lang, "ticket_view", id=tk["id"], to=html.escape(BY_ID[tk["leader_id"]].short[lang]),
                             st=t(lang, "closed" if tk["closed"] else "open")), reply_markup=kb)


async def show_profile(m: Message, lang: str):
    u = await db.user(m.chat.id)
    kb = InlineKeyboardMarkup(inline_keyboard=[[InlineKeyboardButton(text=t(lang, "profile_edit"), callback_data="pedit")]])
    if not (u["full_name"] and u["status"] and u["phone"]):
        return await scr(m, t(lang, "profile_empty"), reply_markup=menu_kb(lang))
    await scr(m, t(lang, "profile", name=html.escape(u["full_name"]), status=t(lang, "status")[u["status"]],
                     phone=html.escape(u["phone"])), reply_markup=kb)


@router.message(F.text.in_(all_variants("m_profile")))
async def profile(m: Message, state: FSMContext):
    eat(m)
    await state.clear()
    await show_profile(m, await lang_of(m.from_user.id))


@router.callback_query(F.data == "pedit")
async def pedit(c: CallbackQuery, state: FSMContext):
    lang = await lang_of(c.from_user.id)
    await c.answer()
    await state.clear()
    await state.update_data(profile_only=True)
    await state.set_state(Form.name)
    await scr(c.message, t(lang, "ask_name"), reply_markup=cancel_kb(lang))


# ------------------------------------------------------------------ conversation (user <-> leader)
@router.callback_query(F.data.startswith("UR:"))
async def user_reply_btn(c: CallbackQuery, state: FSMContext):
    lang = await lang_of(c.from_user.id)
    tk = await db.ticket(int(c.data[3:]))
    await c.answer()
    if not tk or tk["user_id"] != c.from_user.id:
        return
    if tk["closed"]:
        return await scr(c.message, t(lang, "ticket_closed"))
    await state.clear()
    await state.set_state(Reply.user)
    await state.update_data(ticket=tk["id"])
    await scr(c.message, t(lang, "ask_reply"), reply_markup=cancel_kb(lang))


async def user_to_leader(m: Message, bot: Bot, tid: int, ids: list[int] | None = None):
    lang = await lang_of(m.from_user.id)
    tk = await db.ticket(tid)
    if tk["closed"]:
        return await done(m, t(lang, "ticket_closed"))
    mid = await db.add_msg(tid, "user", m.chat.id, (ids or [m.message_id])[0], text=m.text, ids=ids_str(ids or []))
    ok = await deliver_user_msg(bot, await db.one("SELECT * FROM messages WHERE id=?", mid))
    await done(m, t(lang, "user_reply_sent") if ok else t(lang, "sent_pending", id=tid))


@router.message(Reply.user, CONTENT)
async def user_reply_msg(m: Message, state: FSMContext, bot: Bot):
    ids = await album_ids(m)
    if ids is None:
        return
    tid = (await state.get_data())["ticket"]
    await state.clear()
    await user_to_leader(m, bot, tid, ids)


@router.callback_query(F.data.startswith("LR:"))
async def leader_reply_btn(c: CallbackQuery, state: FSMContext):
    tk = await db.ticket(int(c.data[3:]))
    await c.answer()
    if not tk or tk["leader_id"] not in await db.leader_of_chat(c.from_user.id):
        return
    await state.clear()
    await state.set_state(Reply.leader)
    await state.update_data(ticket=tk["id"])
    await scr(c.message, f"✍️ <b>#{tk['id']}</b> — javobingizni yozing (matn, rasm, fayl, ovoz).\nBekor qilish: /cancel")


async def leader_to_user(m: Message, bot: Bot, tid: int, ids: list[int] | None = None):
    tk = await db.ticket(tid)
    if await deliver_leader_msg(bot, tk, m, ids):
        await done(m, "✅ Yuborildi.")
    else:
        await done(m, "⚠️ Foydalanuvchiga yetkazib bo'lmadi (botni bloklagan bo'lishi mumkin).")


@router.message(Reply.leader, CONTENT)
async def leader_reply_msg(m: Message, state: FSMContext, bot: Bot):
    ids = await album_ids(m)
    if ids is None:
        return
    tid = (await state.get_data())["ticket"]
    await state.clear()
    await leader_to_user(m, bot, tid, ids)


@router.callback_query(F.data.startswith("LC:"))
async def leader_close(c: CallbackQuery, bot: Bot):
    tk = await db.ticket(int(c.data[3:]))
    await c.answer()
    if not tk or tk["leader_id"] not in await db.leader_of_chat(c.from_user.id):
        return
    await db.run("UPDATE tickets SET closed=1 WHERE id=?", tk["id"])
    realtime.notify(tk["id"])
    try:
        await c.message.edit_reply_markup(reply_markup=leader_kb(tk["id"], closed=True))
    except TelegramBadRequest:
        pass
    await c.message.answer(f"✅ #{tk['id']} yopildi.")
    lang = await lang_of(tk["user_id"])
    try:
        await bot.send_message(tk["user_id"], t(lang, "ticket_closed_user", id=tk["id"]))
    except (TelegramForbiddenError, TelegramBadRequest):
        pass


@router.message(F.reply_to_message, CONTENT)
async def swipe_reply(m: Message, bot: Bot, state: FSMContext):
    """Xabarga 'reply' qilib yozish: rahbar -> foydalanuvchi, foydalanuvchi -> rahbar."""
    if await state.get_state():
        return await fallback(m, state)
    tid = await db.mapped(m.chat.id, m.reply_to_message.message_id)
    if not tid:
        return await fallback(m, state)
    tk = await db.ticket(tid)
    if tk["user_id"] == m.from_user.id:
        return await user_to_leader(m, bot, tid)
    if tk["leader_id"] in await db.leader_of_chat(m.from_user.id):
        return await leader_to_user(m, bot, tid)



# ------------------------------------------------------------------ arxiv: yil -> oy -> kun -> murojaat
MONTHS = ["", "Yanvar", "Fevral", "Mart", "Aprel", "May", "Iyun", "Iyul", "Avgust", "Sentabr", "Oktabr", "Noyabr", "Dekabr"]
TZ = "'+5 hours'"   # O'zbekiston vaqti (UTC+5)


async def arch_where(uid: int):
    """Admin hammasini, rahbar faqat o'ziga yo'llanganlarni ko'radi."""
    if uid in config.ADMIN_IDS:
        return "1=1", []
    ids = await db.leader_of_chat(uid)
    if not ids:
        return None, []
    return f"leader_id IN ({','.join('?' * len(ids))})", list(ids)


def grid(buttons: list, per_row: int) -> list:
    return [buttons[i:i + per_row] for i in range(0, len(buttons), per_row)]


def btn(text: str, data: str) -> InlineKeyboardButton:
    return InlineKeyboardButton(text=text, callback_data=data)


@router.message(Command("murojaatlar"))
async def arch_cmd(m: Message, state: FSMContext):
    await state.clear()
    eat(m)
    await arch_years(m, m.from_user.id)


async def arch_years(msg: Message, uid: int):
    w, a = await arch_where(uid)
    if not w:
        return await scr(msg, "⛔️ Bu bo'lim faqat adminlar va rahbarlar uchun.")
    rows = await db.all(f"SELECT strftime('%Y', created, {TZ}) y, COUNT(*) n FROM tickets WHERE {w} GROUP BY y ORDER BY y DESC", *a)
    if not rows:
        return await scr(msg, "📂 Murojaatlar hali yo'q.")
    kb = grid([btn(f"{r['y']} ({r['n']})", f"A:m:{r['y']}") for r in rows], 2)
    await scr(msg, "📂 <b>Murojaatlar</b>\nYilni tanlang:", reply_markup=InlineKeyboardMarkup(inline_keyboard=kb))


@router.callback_query(F.data.startswith("A:"))
async def arch_cb(c: CallbackQuery):
    await c.answer()
    msg, uid = c.message, c.from_user.id
    w, a = await arch_where(uid)
    if not w:
        return
    parts = c.data.split(":")
    kind, arg = parts[1], (parts[2] if len(parts) > 2 else "")
    if kind == "y":
        return await arch_years(msg, uid)
    if kind == "m" and re.fullmatch(r"\d{4}", arg):                       # oylar
        rows = await db.all(f"SELECT strftime('%m', created, {TZ}) mo, COUNT(*) n FROM tickets WHERE {w} "
                            f"AND strftime('%Y', created, {TZ})=? GROUP BY mo ORDER BY mo DESC", *a, arg)
        kb = grid([btn(f"{MONTHS[int(r['mo'])]} ({r['n']})", f"A:d:{arg}-{r['mo']}") for r in rows], 2)
        kb.append([btn("⬅️ Orqaga", "A:y")])
        return await scr(msg, f"📂 <b>{arg}</b>\nOyni tanlang:", reply_markup=InlineKeyboardMarkup(inline_keyboard=kb))
    if kind == "d" and re.fullmatch(r"\d{4}-\d{2}", arg):                  # kunlar
        rows = await db.all(f"SELECT strftime('%d', created, {TZ}) d, COUNT(*) n FROM tickets WHERE {w} "
                            f"AND strftime('%Y-%m', created, {TZ})=? GROUP BY d ORDER BY d DESC", *a, arg)
        kb = grid([btn(f"{int(r['d'])}-kun ({r['n']})", f"A:t:{arg}-{r['d']}") for r in rows], 3)
        kb.append([btn("⬅️ Orqaga", f"A:m:{arg[:4]}")])
        y, mo = arg.split("-")
        return await scr(msg, f"📂 <b>{MONTHS[int(mo)]} {y}</b>\nKunni tanlang:",
                         reply_markup=InlineKeyboardMarkup(inline_keyboard=kb))
    if kind == "t" and re.fullmatch(r"\d{4}-\d{2}-\d{2}", arg):            # shu kundagi murojaat raqamlari
        rows = await db.all(f"SELECT id, leader_id, closed FROM tickets WHERE {w} "
                            f"AND date(created, {TZ})=? ORDER BY id DESC LIMIT 80", *a, arg)
        kb = grid([btn(f"#{r['id']} {'⚪️' if r['closed'] else '🟢'} {BY_ID[r['leader_id']].short['uz'][:16]}",
                       f"A:v:{r['id']}") for r in rows], 2)
        kb.append([btn("⬅️ Orqaga", f"A:d:{arg[:7]}")])
        y, mo, d = arg.split("-")
        return await scr(msg, f"📂 <b>{int(d)}-{MONTHS[int(mo)].lower()} {y}</b>\nMurojaat raqamini tanlang (🟢 ochiq, ⚪️ yopilgan):",
                         reply_markup=InlineKeyboardMarkup(inline_keyboard=kb))
    if kind == "v" and arg.isdigit():                                       # bitta murojaat
        tk = await db.one(f"SELECT *, date(created, {TZ}) day FROM tickets WHERE id=? AND {w}", int(arg), *a)
        if not tk:
            return
        ld = BY_ID[tk["leader_id"]]
        uname = f"@{tk['username']}" if tk["username"] else "—"
        head = (f"📨 <b>Murojaat #{tk['id']}</b> — {'⚪️ yopilgan' if tk['closed'] else '🟢 ochiq'}\n"
                f"🎯 {html.escape(ld.name['uz'])} ({html.escape(ld.post['uz'])})\n"
                f"👤 {html.escape(tk['name'])} · {T['uz']['status'][tk['status']]}\n"
                f"📞 {html.escape(tk['phone'])} · {uname} · <code>{tk['user_id']}</code>\n")
        ms = await db.all(f"SELECT *, strftime('%d.%m %H:%M', created, {TZ}) t FROM messages WHERE ticket_id=? ORDER BY id", tk["id"])
        body, media = "", []
        for r in ms:
            who = "👤" if r["sender"] == "user" else "🧑‍💼"
            if r["text"]:
                body += f"\n{who} <i>{r['t']}</i>\n{html.escape(r['text'])}\n"
            else:
                body += f"\n{who} <i>{r['t']}</i>\n📎 (fayl / rasm / ovoz — pastda)\n"
                media.append(r)
        text = (head + body)[:3900]
        kb = InlineKeyboardMarkup(inline_keyboard=[[btn("⬅️ Orqaga", f"A:t:{tk['day']}")]])
        await wipe(msg.bot, msg.chat.id)
        for r in media:      # media avval yuboriladi, ekran xabari oxirida (tugma doim pastda)
            try:
                if r["ids"]:
                    cms = await msg.bot.copy_messages(msg.chat.id, r["src_chat"], [int(x) for x in r["ids"].split(",")])
                else:
                    cms = [await msg.bot.copy_message(msg.chat.id, r["src_chat"], r["src_msg"])]
                for cm in cms:
                    track(msg.chat.id, cm.message_id)
            except Exception:
                pass
        sm = await msg.answer(text, reply_markup=kb)
        track(msg.chat.id, sm.message_id)
        return


# ------------------------------------------------------------------ search by text / fallback
@router.message(F.text, ~F.text.startswith("/"))
async def fallback(m: Message, state: FSMContext = None):
    if state and await state.get_state():
        return
    lang = await lang_of(m.from_user.id)
    q = m.text.lower().strip()
    if len(q) >= 3:
        found = [l for l in LEADERS if any(q in s.lower() for d in (l.name, l.post, l.short) for s in d.values())]
        if found:
            return await m.answer(leaders_text(lang, t(lang, "search_res"), found), reply_markup=leaders_kb(lang, found))
    await m.answer(t(lang, "nomatch"), reply_markup=menu_kb(lang))


# ------------------------------------------------------------------ admin
admin = Router()
admin.message.filter(F.chat.type == "private", F.from_user.id.in_(config.ADMIN_IDS))


@admin.message(Command("leaders"))
async def a_leaders(m: Message, bot: Bot):
    uname = await bot_username(bot)
    lines = ["<b>Rahbarlar va ulanish havolalari</b>\n(rahbar havolani o'z Telegramida ochib «Start» bosadi)\n"]
    for l in LEADERS:
        r = await db.one("SELECT tg_id, code FROM leader_accounts WHERE leader_id=?", l.id)
        st = f"✅ <code>{r['tg_id']}</code>" if r["tg_id"] else "❌ ulanmagan"
        lines.append(f"<b>{html.escape(l.short['uz'])}</b> — {html.escape(initials(l.name['uz']))}\n"
                     f"id: <code>{l.id}</code> · {st}\nhttps://t.me/{uname}?start=lead_{r['code']}\n")
    text = "\n".join(lines)
    for i in range(0, len(text), 3800):
        await m.answer(text[i:i + 3800], disable_web_page_preview=True)


HELP_EDIT = ("✏️ <b>Rahbar ma'lumotlarini o'zgartirish</b>\n"
             "<code>/setname rektor uz Familiya Ism Sharif</code>\n"
             "<code>/setpost rektor uz Lavozim matni</code>\n"
             "Tillar: uz / ru / en. Rasm: rasmni <b>«Fayl»</b> sifatida (siqilmasin) yuborib, izohiga <code>/setphoto rektor</code> yozing.\n"
             "Rahbar id'lari: /leaders")


async def _edit_texts(m: Message, command: CommandObject, key: str):
    a = (command.args or "").split(maxsplit=2)
    if len(a) < 3 or a[0] not in BY_ID or a[1] not in ("uz", "ru", "en"):
        return await m.answer(HELP_EDIT)
    try:
        await leader_admin.update_texts(a[0], **{key: {a[1]: a[2]}})
    except leader_admin.EditError:
        return await m.answer("⚠️ Matn 2–200 belgi bo'lishi kerak (yoki id noto'g'ri).")
    l = BY_ID[a[0]]
    await m.answer(f"✅ {html.escape(l.name['uz'])} — {html.escape(l.post['uz'])}")


@admin.message(Command("setname"))
async def a_setname(m: Message, command: CommandObject):
    await _edit_texts(m, command, "name")


@admin.message(Command("setpost"))
async def a_setpost(m: Message, command: CommandObject):
    await _edit_texts(m, command, "post")


@admin.message(Command("editleader"))
async def a_editleader(m: Message):
    await m.answer(HELP_EDIT)


@admin.message(F.photo | F.document, F.caption.startswith("/setphoto"))
async def a_setphoto(m: Message, bot: Bot):
    """Eng yaxshi sifat uchun rasmni «Fayl» (Document) sifatida yuboring — Telegram uni siqmaydi."""
    parts = m.caption.split()
    if len(parts) < 2 or parts[1] not in BY_ID:
        return await m.answer(HELP_EDIT)
    if m.document and not (m.document.mime_type or "").startswith("image/"):
        return await m.answer("⚠️ Faqat rasm fayli (JPG/PNG/WEBP).")
    import io
    buf = io.BytesIO()
    await bot.download(m.document or m.photo[-1], destination=buf)
    try:
        await leader_admin.set_photo(parts[1], buf.getvalue())
    except leader_admin.EditError as e:
        return await m.answer(f"⚠️ Rasm qabul qilinmadi ({e}). JPG/PNG/WEBP, 8 MB gacha.")
    note = "" if m.document else "\nℹ️ Eng yaxshi sifat uchun keyingi safar rasmni «Fayl» sifatida yuboring (siqilmaydi)."
    await m.answer("✅ Rasm yangilandi (4:5 formatga keltirildi)." + note)


@admin.message(Command("bind"))
async def a_bind(m: Message, command: CommandObject, bot: Bot):
    p = (command.args or "").split()
    if len(p) != 2 or p[0] not in BY_ID or not p[1].isdigit():
        return await m.answer("Format: /bind <leader_id> <telegram_id>")
    await db.run("UPDATE leader_accounts SET tg_id=? WHERE leader_id=?", int(p[1]), p[0])
    await m.answer("✅ Ulandi.")
    ok, total = await flush_pending(bot, p[0])
    if total:
        await m.answer(f"📬 Kutilayotgan murojaatlar: {ok}/{total} ta yetkazildi.")


@admin.message(Command("unbind"))
async def a_unbind(m: Message, command: CommandObject):
    if (command.args or "") not in BY_ID:
        return await m.answer("Format: /unbind <leader_id>")
    await db.run("UPDATE leader_accounts SET tg_id=NULL WHERE leader_id=?", command.args)
    await m.answer("✅ Uzildi.")


@admin.message(Command("ban", "unban"))
async def a_ban(m: Message, command: CommandObject):
    if not (command.args or "").strip().isdigit():
        return await m.answer("Format: /ban <telegram_id> yoki /unban <telegram_id>")
    await db.set_user(int(command.args), banned=1 if command.command == "ban" else 0)
    await m.answer("✅ Bajarildi.")


@admin.message(Command("stats"))
async def a_stats(m: Message):
    n_u = (await db.one("SELECT COUNT(*) n FROM users"))["n"]
    n_t = (await db.one("SELECT COUNT(*) n FROM tickets"))["n"]
    n_o = (await db.one("SELECT COUNT(*) n FROM tickets WHERE closed=0"))["n"]
    per = await db.all("SELECT leader_id, COUNT(*) n FROM tickets GROUP BY leader_id ORDER BY n DESC")
    lines = [f"👥 Foydalanuvchilar: {n_u}\n📨 Murojaatlar: {n_t} (ochiq: {n_o})\n"]
    lines += [f"• {html.escape(BY_ID[r['leader_id']].short['uz'])}: {r['n']}" for r in per]
    await m.answer("\n".join(lines))
