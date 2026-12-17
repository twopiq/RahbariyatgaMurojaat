import secrets
import aiosqlite
from .config import DB_PATH
from . import leaders, realtime
from .leaders import LEADERS

SCHEMA = """
CREATE TABLE IF NOT EXISTS users(
  tg_id INTEGER PRIMARY KEY, lang TEXT, full_name TEXT, status TEXT, phone TEXT,
  banned INTEGER DEFAULT 0, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS leader_accounts(
  leader_id TEXT PRIMARY KEY, tg_id INTEGER, code TEXT UNIQUE);
CREATE TABLE IF NOT EXISTS tickets(
  id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, leader_id TEXT NOT NULL,
  name TEXT, status TEXT, phone TEXT, username TEXT,
  closed INTEGER DEFAULT 0, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS messages(
  id INTEGER PRIMARY KEY AUTOINCREMENT, ticket_id INTEGER NOT NULL, sender TEXT NOT NULL,
  src_chat INTEGER, src_msg INTEGER, delivered INTEGER DEFAULT 0, created TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS msg_map(
  chat_id INTEGER, message_id INTEGER, ticket_id INTEGER, PRIMARY KEY(chat_id, message_id));
CREATE TABLE IF NOT EXISTS leader_overrides(
  leader_id TEXT PRIMARY KEY, name_uz TEXT, name_ru TEXT, name_en TEXT,
  post_uz TEXT, post_ru TEXT, post_en TEXT, card TEXT);
CREATE INDEX IF NOT EXISTS ix_t_user ON tickets(user_id);
"""


class DB:
    def __init__(self):
        self.c: aiosqlite.Connection = None

    async def init(self):
        DB_PATH.parent.mkdir(parents=True, exist_ok=True)
        self.c = await aiosqlite.connect(DB_PATH)
        self.c.row_factory = aiosqlite.Row
        await self.c.executescript(SCHEMA)
        cols = {r["name"] for r in await self.all("PRAGMA table_info(messages)")}
        if "text" not in cols:
            await self.c.execute("ALTER TABLE messages ADD COLUMN text TEXT")
        if "ids" not in cols:      # albom: vergul bilan ajratilgan xabar id'lari
            await self.c.execute("ALTER TABLE messages ADD COLUMN ids TEXT")
        for l in LEADERS:
            await self.c.execute("INSERT OR IGNORE INTO leader_accounts(leader_id, code) VALUES(?,?)",
                                 (l.id, secrets.token_urlsafe(9)))
        await self.c.commit()
        for r in await self.all("SELECT * FROM leader_overrides"):
            leaders.apply_override(r)

    async def one(self, q, *a):
        async with self.c.execute(q, a) as cur:
            return await cur.fetchone()

    async def all(self, q, *a):
        async with self.c.execute(q, a) as cur:
            return await cur.fetchall()

    async def run(self, q, *a):
        cur = await self.c.execute(q, a)
        await self.c.commit()
        return cur.lastrowid

    # --- users
    async def user(self, tg_id):
        u = await self.one("SELECT * FROM users WHERE tg_id=?", tg_id)
        if not u:
            await self.run("INSERT INTO users(tg_id) VALUES(?)", tg_id)
            u = await self.one("SELECT * FROM users WHERE tg_id=?", tg_id)
        return u

    async def set_user(self, tg_id, **kw):
        await self.user(tg_id)
        cols = ", ".join(f"{k}=?" for k in kw)
        await self.run(f"UPDATE users SET {cols} WHERE tg_id=?", *kw.values(), tg_id)

    # --- leaders
    async def leader_tg(self, leader_id):
        r = await self.one("SELECT tg_id FROM leader_accounts WHERE leader_id=?", leader_id)
        return r["tg_id"] if r else None

    async def leader_of_chat(self, tg_id):
        r = await self.all("SELECT leader_id FROM leader_accounts WHERE tg_id=?", tg_id)
        return [x["leader_id"] for x in r]

    # --- tickets
    async def new_ticket(self, user_id, leader_id, name, status, phone, username):
        return await self.run("INSERT INTO tickets(user_id,leader_id,name,status,phone,username) VALUES(?,?,?,?,?,?)",
                              user_id, leader_id, name, status, phone, username)

    async def ticket(self, tid):
        return await self.one("SELECT * FROM tickets WHERE id=?", tid)

    async def add_msg(self, ticket_id, sender, chat, msg, delivered=0, text=None, ids=None):
        mid = await self.run("INSERT INTO messages(ticket_id,sender,src_chat,src_msg,delivered,text,ids) VALUES(?,?,?,?,?,?,?)",
                             ticket_id, sender, chat, msg, delivered, text, ids)
        realtime.notify(ticket_id)      # ochiq Mini App'lar darhol yangilansin
        return mid

    async def map_msg(self, chat_id, message_id, ticket_id):
        await self.run("INSERT OR REPLACE INTO msg_map VALUES(?,?,?)", chat_id, message_id, ticket_id)

    async def mapped(self, chat_id, message_id):
        r = await self.one("SELECT ticket_id FROM msg_map WHERE chat_id=? AND message_id=?", chat_id, message_id)
        return r["ticket_id"] if r else None

    async def recent_count(self, user_id):
        r = await self.one("SELECT COUNT(*) n FROM tickets WHERE user_id=? AND created > datetime('now','-1 hour')", user_id)
        return r["n"]


db = DB()
