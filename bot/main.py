import asyncio
import logging

from aiogram import Bot, Dispatcher
from aiogram.client.default import DefaultBotProperties
from aiogram.enums import ParseMode
from aiogram.fsm.storage.memory import MemoryStorage
from aiogram.types import BotCommand, MenuButtonWebApp, WebAppInfo

from . import config
from .db import db
from .handlers import admin, router


async def main():
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
    if not config.BOT_TOKEN:
        raise SystemExit("BOT_TOKEN topilmadi (.env faylini tekshiring)")
    await db.init()
    if config.TEST_MODE and config.ADMIN_IDS:
        await db.run("UPDATE leader_accounts SET tg_id=? WHERE leader_id='test'", min(config.ADMIN_IDS))
        logging.warning("TEST_MODE yoqilgan: 'test' rahbari %s ga ulandi", min(config.ADMIN_IDS))
    bot = Bot(config.BOT_TOKEN, default=DefaultBotProperties(parse_mode=ParseMode.HTML))
    dp = Dispatcher(storage=MemoryStorage())
    dp.include_router(admin)    # admin buyruqlari birinchi
    dp.include_router(router)
    await bot.set_my_commands([BotCommand(command="start", description="Boshlash / Start / Начать"),
                               BotCommand(command="cancel", description="Bekor qilish / Cancel / Отмена")])
    runner = None
    if config.WEBAPP_URL:
        from .webapp import start_web
        runner = await start_web(bot)
        await bot.set_chat_menu_button(menu_button=MenuButtonWebApp(text="Murojaat", web_app=WebAppInfo(url=config.WEBAPP_URL)))
    else:
        logging.warning("WEBAPP_URL berilmagan: Mini App o'chiq (faqat bot ishlaydi)")
    try:
        await dp.start_polling(bot, allowed_updates=dp.resolve_used_update_types())
    finally:
        if runner:
            await runner.cleanup()
        await bot.session.close()
        await db.c.close()


if __name__ == "__main__":
    try:
        asyncio.run(main())
    except (KeyboardInterrupt, asyncio.CancelledError):
        print("\nBot to'xtatildi.")
