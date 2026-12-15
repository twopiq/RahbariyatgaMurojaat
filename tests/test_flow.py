"""Oqim testi: Telegram o'rniga soxta sessiya. Ishga tushirish: python -m tests.test_flow"""
import asyncio, os, tempfile, datetime as dt

os.environ["DB_PATH"] = tempfile.mktemp(suffix=".sqlite3")
os.environ["ADMIN_IDS"] = "9000"
os.environ["BOT_USERNAME"] = "testbot"

from aiogram import Bot, Dispatcher
from aiogram.client.default import DefaultBotProperties
from aiogram.client.session.base import BaseSession
from aiogram.enums import ParseMode
from aiogram.fsm.storage.memory import MemoryStorage
from aiogram.methods import (AnswerCallbackQuery, CopyMessage, CopyMessages, DeleteMessage, EditMessageReplyMarkup, GetMe,
                             SendMessage, SendPhoto)
from aiogram.types import (CallbackQuery, Chat, Message, MessageId, PhotoSize, Update, User, Contact)

from bot import config
from bot.db import db
from bot import handlers as H
from bot.handlers import admin, router
H.ALBUM_IDLE = 0.4

LOG = []
_mid = [100]


class Fake(BaseSession):
    async def close(self): ...
    async def stream_content(self, *a, **k): ...

    async def make_request(self, bot, method, timeout=None):
        LOG.append(method)
        if isinstance(method, (SendMessage, SendPhoto)):
            _mid[0] += 1
            kw = {}
            if isinstance(method, SendPhoto):
                kw["photo"] = [PhotoSize(file_id="FID", file_unique_id="u", width=1, height=1)]
            else:
                kw["text"] = method.text
            return Message(message_id=_mid[0], date=dt.datetime.now(), chat=Chat(id=method.chat_id, type="private"), **kw)
        if isinstance(method, CopyMessages):
            return [MessageId(message_id=_mid[0] + i + 1) for i, _ in enumerate(method.message_ids)]
        if isinstance(method, CopyMessage):
            _mid[0] += 1
            return MessageId(message_id=_mid[0])
        if isinstance(method, GetMe):
            return User(id=1, is_bot=True, first_name="b", username="testbot")
        return True


bot = Bot("1:TEST", session=Fake(), default=DefaultBotProperties(parse_mode=ParseMode.HTML))
dp = Dispatcher(storage=MemoryStorage())
dp.include_router(admin); dp.include_router(router)
_uid = [0]


def msg(uid, text=None, reply_to=None, contact=None, photo=False, group=None):
    _mid[0] += 1
    extra = dict(photo=[PhotoSize(file_id='F', file_unique_id='u', width=1, height=1)], media_group_id=group, caption=text) if photo else {}
    return Message(**extra, message_id=_mid[0], date=dt.datetime.now(), chat=Chat(id=uid, type="private"),
                   from_user=User(id=uid, is_bot=False, first_name="U", username=f"u{uid}"), text=None if photo else text,
                   reply_to_message=reply_to, contact=contact)


async def say(uid, text, **k):
    _uid[0] += 1
    await dp.feed_update(bot, Update(update_id=_uid[0], message=msg(uid, text, **k)))


async def tap(uid, data, on=None):
    _uid[0] += 1
    m = on or msg(uid, "x")
    m = m.model_copy(update={"chat": Chat(id=uid, type="private")})
    await dp.feed_update(bot, Update(update_id=_uid[0], callback_query=CallbackQuery(
        id="1", chat_instance="c", from_user=User(id=uid, is_bot=False, first_name="U", username=f"u{uid}"),
        message=m, data=data)))


def sent_to(chat, since=0):
    return [(m.__class__.__name__, getattr(m, "text", None) or getattr(m, "caption", None))
            for m in LOG[since:] if getattr(m, "chat_id", None) == chat]


async def main():
    await db.init()
    U, L = 1001, 5000
    await say(U, "/start"); await tap(U, "lang:uz")
    await say(U, "✍️ Murojaat yuborish")
    await tap(U, "L:rektor"); await tap(U, "W:rektor")
    await say(U, "Ali Valiyev"); await tap(U, "S:student"); await say(U, "+998901234567")
    await say(U, "Salom, savolim bor."); await tap(U, "go")
    t = await db.one("SELECT * FROM tickets"); assert t["leader_id"] == "rektor" and t["phone"] == "+998901234567"
    assert (await db.one("SELECT delivered d FROM messages"))["d"] == 0, "rahbar ulanmagan -> kutishda"
    assert any("ulanmagan" in (getattr(m, "text", "") or "") for m in LOG if getattr(m, "chat_id", 0) == 9000)
    # rahbar ulanadi
    code = (await db.one("SELECT code FROM leader_accounts WHERE leader_id='rektor'"))["code"]
    n = len(LOG); await say(L, f"/start lead_{code}")
    out = sent_to(L, n); print("leader got:", out)
    assert (await db.one("SELECT delivered d FROM messages"))["d"] == 1
    assert any("Yangi murojaat" in (x[1] or "") for x in out)
    # rahbar javob beradi
    await tap(L, f"LR:{t['id']}"); n = len(LOG); await say(L, "Javobim shu.")
    print("user got:", sent_to(U, n))
    assert any(isinstance(m, CopyMessage) and m.chat_id == U for m in LOG[n:])
    # foydalanuvchi swipe-reply
    reply_to = Message(message_id=(await db.one("SELECT MAX(message_id) m FROM msg_map WHERE chat_id=?", U))["m"],
                       date=dt.datetime.now(), chat=Chat(id=U, type="private"))
    n = len(LOG); await say(U, "Rahmat!", reply_to=reply_to)
    assert any(isinstance(m, SendMessage) and m.chat_id == L and "Rahmat!" in m.text and m.reply_markup for m in LOG[n:]), "user->leader"
    # foydalanuvchi tugma orqali
    await tap(U, f"UR:{t['id']}"); n = len(LOG); await say(U, "Yana savol")
    assert any(isinstance(m, SendMessage) and m.chat_id == L and "Yana savol" in m.text for m in LOG[n:])
    # yopish
    n = len(LOG); await tap(L, f"LC:{t['id']}")
    assert (await db.ticket(t["id"]))["closed"] == 1
    assert any("yopildi" in (x[1] or "") for x in sent_to(U, n))
    # qidiruv, ruscha til, admin
    n = len(LOG); await say(U, "kamilova")
    assert any(isinstance(m, SendMessage) and m.reply_markup and "Kamilova" in m.text for m in LOG[n:])
    n = len(LOG); await say(9000, "/setname rektor uz Teshabayev Tulkin Zakirovich"); await say(9000, "/setpost rektor en The Rector")
    from bot.leaders import BY_ID
    assert BY_ID["rektor"].name["uz"] == "Teshabayev Tulkin Zakirovich" and BY_ID["rektor"].post["en"] == "The Rector"
    n = len(LOG); await say(U, "/setname rektor uz Hacker"); assert BY_ID["rektor"].name["uz"] != "Hacker"
    n = len(LOG); await say(9000, "/leaders"); await say(9000, "/stats")
    print([ (m.text or "")[:60] for m in LOG[n:] if getattr(m, "chat_id", 0) == 9000])
    # rate limit
    for i in range(6):
        await say(U, "✍️ Murojaat yuborish"); await tap(U, "L:turarjoy"); await tap(U, "W:turarjoy")
        await say(U, f"m{i}"); await tap(U, "go")
    assert (await db.one("SELECT COUNT(*) n FROM tickets"))["n"] == config.MAX_APPEALS_PER_HOUR
    # albom: 2 ta rasm = bitta tasdiqlash oynasi va bitta murojaat (alohida foydalanuvchi: limit tegmasin)
    V = 1002
    await say(V, "/start"); await tap(V, "lang:uz"); await say(V, "✍️ Murojaat yuborish")
    await tap(V, "L:rektor"); await tap(V, "W:rektor")
    await say(V, "Vali Aliyev"); await tap(V, "S:staff"); await say(V, "+998901112233")
    n = len(LOG); k = len((await db.all("SELECT id FROM tickets")))

    async def photo():
        _uid[0] += 1
        await dp.feed_update(bot, Update(update_id=_uid[0], message=msg(V, "albom", photo=True, group="G1")))
    async def late():
        await asyncio.sleep(0.3); await photo()
    await asyncio.gather(photo(), photo(), late())
    conf = [m for m in LOG[n:] if isinstance(m, SendMessage) and m.chat_id == V and "Murojaatni tekshiring" in m.text]
    assert len(conf) == 1, f"albom uchun {len(conf)} ta tasdiqlash oynasi"
    n = len(LOG); await tap(V, "go")
    assert any(isinstance(m, CopyMessages) for m in LOG[n:]), "albom rahbarga nusxalanmadi"
    assert len(await db.all("SELECT id FROM tickets")) == k + 1
    assert len((await db.one("SELECT ids FROM messages ORDER BY id DESC LIMIT 1"))["ids"].split(",")) == 3, "3 ta rasm bo'lishi kerak"
    # arxiv: yil -> oy -> kun -> murojaat
    n = len(LOG); await say(9000, "/murojaatlar")
    kb = [m for m in LOG[n:] if isinstance(m, SendMessage) and m.chat_id == 9000][-1].reply_markup.inline_keyboard
    for _ in range(4):
        d = kb[0][0].callback_data; print("arxiv ->", kb[0][0].text, d)
        n = len(LOG); await tap(9000, d)
        out = [m for m in LOG[n:] if isinstance(m, SendMessage) and m.chat_id == 9000][-1]
        kb = out.reply_markup.inline_keyboard
    assert "Murojaat #" in out.text and "+998" in out.text, out.text
    n = len(LOG); await say(U, "/murojaatlar")   # oddiy foydalanuvchi -> ruxsat yo'q
    assert any("faqat adminlar" in (getattr(m, "text", "") or "") for m in LOG[n:])
    dels = [m for m in LOG if isinstance(m, DeleteMessage)]
    assert len(dels) > 15, len(dels)   # ekran xabarlari o'chirilmoqda
    print("OK, o'chirilgan xabarlar:", len(dels))
    await db.c.close()

asyncio.run(main())
