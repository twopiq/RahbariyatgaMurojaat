"""Real vaqt: murojaatga yangi xabar kelganda shu murojaatni ochib turgan Mini App'larga signal yuboradi (SSE)."""
import asyncio

_subs: dict[int, set] = {}


def subscribe(ticket_id: int) -> asyncio.Queue:
    q = asyncio.Queue()
    _subs.setdefault(ticket_id, set()).add(q)
    return q


def unsubscribe(ticket_id: int, q) -> None:
    s = _subs.get(ticket_id)
    if s:
        s.discard(q)
        if not s:
            _subs.pop(ticket_id, None)


def notify(ticket_id: int) -> None:
    for q in list(_subs.get(ticket_id, ())):
        q.put_nowait(1)
