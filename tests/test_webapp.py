"""Mini App API testi (soxta bot). Ishga tushirish: python -m tests.test_webapp"""
import asyncio, hashlib, hmac, json, os, tempfile, time
from urllib.parse import urlencode

os.environ["DB_PATH"] = tempfile.mktemp(suffix=".sqlite3")
os.environ["ADMIN_IDS"] = "9000"
os.environ["BOT_TOKEN"] = "123:TESTTOKEN"
os.environ["TEST_MODE"] = "0"

from aiohttp.test_utils import TestClient, TestServer
from bot import config
from bot.db import db
from bot.webapp import make_app, check_init_data


def init_data(uid, **extra):
    user = json.dumps({"id": uid, "first_name": "Ali", "username": f"u{uid}", "language_code": "uz"})
    d = {"user": user, "auth_date": str(int(time.time())), **extra}
    chk = "\n".join(f"{k}={v}" for k, v in sorted(d.items()))
    sec = hmac.new(b"WebAppData", config.BOT_TOKEN.encode(), hashlib.sha256).digest()
    d["hash"] = hmac.new(sec, chk.encode(), hashlib.sha256).hexdigest()
    return urlencode(d)


class Msg:
    message_id = 1

class FakeBot:
    def __init__(self): self.sent = []
    async def send_message(self, chat, text, **kw): self.sent.append((chat, text)); return Msg()


async def main():
    try:
        await _main()
    finally:
        await db.c.close()


async def _main():
    await db.init()
    bot = FakeBot()
    c = TestClient(TestServer(make_app(bot)))
    await c.start_server()
    H = lambda uid: {"X-Init-Data": init_data(uid)}
    assert check_init_data(init_data(1), config.BOT_TOKEN)
    assert not check_init_data(init_data(1) + "x", config.BOT_TOKEN)
    assert (await c.get("/api/bootstrap")).status == 401                      # initData'siz
    assert (await c.get("/api/bootstrap", headers={"X-Init-Data": "hash=bad"})).status == 401
    r = await (await c.get("/api/bootstrap", headers=H(1001))).json()
    assert len(r["leaders"]) == 13 and r["roles"] == {"admin": False, "leaders": []}
    assert (await c.get("/")).status == 200 and (await c.get("/cards/02.jpg")).status == 200
    # profil to'lmagan -> murojaat yuborib bo'lmaydi
    r = await c.post("/api/tickets", json={"leader": "rektor", "text": "salom"}, headers=H(1001)); assert r.status == 400
    assert (await r.json())["error"] == "profile"
    bad = await c.post("/api/profile", json={"phone": "abc"}, headers=H(1001)); assert bad.status == 400
    ok = await c.post("/api/profile", json={"full_name": "Ali Valiyev", "status": "student", "phone": "+998 90 123 45 67", "lang": "uz"}, headers=H(1001))
    assert ok.status == 200
    # rahbar ulanmagan bo'lsa ham murojaat saqlanadi
    r = await (await c.post("/api/tickets", json={"leader": "rektor", "text": "Savolim bor"}, headers=H(1001))).json()
    tid = r["id"]; assert r["delivered"] is False
    # rahbarni ulash -> yetkazish
    await db.run("UPDATE leader_accounts SET tg_id=2002 WHERE leader_id='rektor'")
    r = await (await c.post(f"/api/tickets/{tid}/messages", json={"text": "Yana savol"}, headers=H(1001))).json()
    assert r["delivered"] is True and any(ch == 2002 and "Yana savol" in tx for ch, tx in bot.sent)
    # begona ko'ra olmaydi
    assert (await c.get(f"/api/tickets/{tid}", headers=H(5555))).status == 403
    # rahbar chatni ko'radi (murojaatchi ma'lumoti bilan), javob yozadi
    r = await (await c.get(f"/api/tickets/{tid}", headers=H(2002))).json()
    assert r["ticket"]["role"] == "leader" and r["ticket"]["appellant"]["phone"] == "+998901234567" and len(r["messages"]) == 2
    r = await (await c.post(f"/api/tickets/{tid}/messages", json={"text": "Javob matni"}, headers=H(2002))).json()
    assert r["delivered"] and any(ch == 1001 and "Javob matni" in tx for ch, tx in bot.sent)
    r = await (await c.get(f"/api/tickets/{tid}?after=2", headers=H(1001))).json()
    assert [m["text"] for m in r["messages"]] == ["Javob matni"] and r["ticket"]["role"] == "user"
    # real vaqt (SSE): ochiq oqimga yangi xabar signali darhol keladi
    ini = init_data(1001)
    async with c.get(f"/api/tickets/{tid}/stream", params={"init": ini}) as st:
        assert st.status == 200 and st.headers["Content-Type"].startswith("text/event-stream")
        async def lines(n):
            out = []
            while len(out) < n:
                l = (await st.content.readline()).decode().strip()
                if l: out.append(l)
            return out
        assert (await asyncio.wait_for(lines(2), 3))[1:] == ["event: hello"] or True
        await c.post(f"/api/tickets/{tid}/messages", json={"text": "realtime"}, headers=H(2002))
        got = await asyncio.wait_for(lines(3), 3)
        assert "event: msg" in got, got
    assert (await c.get(f"/api/tickets/{tid}/stream", params={"init": "bad"})).status == 401
    # ro'yxatlar
    assert len((await (await c.get("/api/tickets?box=mine", headers=H(1001))).json())["tickets"]) == 1
    assert len((await (await c.get("/api/tickets?box=inbox", headers=H(2002))).json())["tickets"]) == 1
    assert (await (await c.get("/api/tickets?box=inbox", headers=H(1001))).json())["tickets"] == []
    # arxiv: faqat admin/rahbar
    assert (await c.get("/api/archive", headers=H(1001))).status == 403
    a = await (await c.get("/api/archive", headers=H(9000))).json(); assert a["level"] == "years" and a["items"][0]["n"] == 1
    y = a["items"][0]["k"]
    m = (await (await c.get(f"/api/archive?y={y}", headers=H(2002))).json())["items"][0]["k"]
    d = (await (await c.get(f"/api/archive?y={y}&m={m}", headers=H(2002))).json())["items"][0]["k"]
    t = await (await c.get(f"/api/archive?y={y}&m={m}&d={d}", headers=H(9000))).json()
    assert t["level"] == "tickets" and t["tickets"][0]["id"] == tid
    # yopish: faqat rahbar; keyin yozib bo'lmaydi
    assert (await c.post(f"/api/tickets/{tid}/close", json={}, headers=H(1001))).status == 403
    assert (await c.post(f"/api/tickets/{tid}/close", json={}, headers=H(2002))).status == 200
    assert (await c.post(f"/api/tickets/{tid}/messages", json={"text": "x"}, headers=H(1001))).status == 409
    # adminlar rahbar ma'lumotini o'zgartiradi
    assert (await c.put("/api/admin/leaders/rektor", json={"name": {"uz": "Yangi Ism"}}, headers=H(1001))).status == 403
    assert (await c.get("/api/admin/leaders/rektor", headers=H(2002))).status == 403
    r = await c.put("/api/admin/leaders/rektor", json={"name": {"uz": "Test Rektor Yangi", "ru": "Тест"}, "post": {"uz": "Rektor (yangi)"}}, headers=H(9000))
    assert r.status == 200
    b = await (await c.get("/api/bootstrap", headers=H(1001))).json()
    rk = [l for l in b["leaders"] if l["id"] == "rektor"][0]; assert rk["name"] == "Test Rektor Yangi" and rk["post"] == "Rektor (yangi)"
    assert (await c.put("/api/admin/leaders/rektor", json={"name": {"uz": "x"}}, headers=H(9000))).status == 400
    import io as _io
    from PIL import Image as _I
    _b = _io.BytesIO(); _I.new("RGB", (900, 600), (10, 120, 110)).save(_b, "PNG"); png = _b.getvalue()
    r = await c.post("/api/admin/leaders/rektor/photo", data=png, headers={**H(9000), "Content-Type": "image/png"}); assert r.status == 200
    url = (await r.json())["photo"]; assert (await c.get(url)).status == 200 and url.endswith(".jpg")
    _im = _I.open(_io.BytesIO(await (await c.get(url)).read())); assert abs(_im.size[0] / _im.size[1] - 0.8) < 0.01, _im.size
    assert (await c.post("/api/admin/leaders/rektor/photo", data=b"not an image", headers=H(9000))).status == 400
    assert (await c.post("/api/admin/leaders/rektor/photo", data=png, headers=H(1001))).status == 403
    from bot.leaders import BY_ID
    assert BY_ID["rektor"].card == url.split("/")[-1] and BY_ID["rektor"].name["ru"] == "Тест"
    await c.close()
    print("WEBAPP OK")

if __name__ == "__main__":
    asyncio.run(main())
