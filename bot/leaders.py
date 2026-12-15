"""Rahbariyat ro'yxati: id, rasm, ism va lavozim (uz / ru / en)."""
from dataclasses import dataclass


@dataclass(frozen=True)
class Leader:
    id: str
    card: str
    name: dict
    post: dict
    group: str  # rector | prorector | faculty | other
    short: dict = None  # tugmadagi qisqa lavozim nomi


LEADERS = [
    Leader("rektor", "02.jpg",
           {"uz": "Teshabayev Tulkin Zakirovich", "ru": "Тешабаев Тулкин Закирович", "en": "Teshabaev Tulkin Zakirovich"},
           {"uz": "Rektor", "ru": "Ректор", "en": "Rector"}, "rector", short={"uz": 'Rektor', "ru": 'Ректор', "en": 'Rector'}),
    Leader("pr_yoshlar", "03.jpg",
           {"uz": "Nasimov Baxtiyor Vasiyevich", "ru": "Насимов Бахтиёр Васиевич", "en": "Nasimov Bakhtiyor Vasiyevich"},
           {"uz": "Yoshlar masalalari va ma'naviy-ma'rifiy ishlar bo'yicha birinchi prorektor",
            "ru": "Первый проректор по делам молодёжи и духовно-просветительской работе",
            "en": "First Vice-Rector for Youth Affairs and Spiritual-Educational Work"}, "prorector", short={"uz": "1-prorektor (yoshlar, ma'naviyat)", "ru": '1-й проректор (молодёжь, духовность)', "en": '1st Vice-Rector (youth)'}),
    Leader("pr_oquv", "04.jpg",
           {"uz": "Kamilova Xalida Xafizovna", "ru": "Камилова Халида Хафизовна", "en": "Kamilova Khalida Khafizovna"},
           {"uz": "O'quv ishlari bo'yicha prorektor", "ru": "Проректор по учебной работе", "en": "Vice-Rector for Academic Affairs"}, "prorector", short={"uz": "Prorektor (o'quv ishlari)", "ru": 'Проректор (учебная работа)', "en": 'Vice-Rector (academic)'}),
    Leader("pr_ilmiy", "05.jpg",
           {"uz": "Mirzayev Nodir Bahodirovich", "ru": "Мирзаев Нодир Баходирович", "en": "Mirzaev Nodir Bahodirovich"},
           {"uz": "Ilmiy ishlar va innovatsiyalar bo'yicha prorektor", "ru": "Проректор по научной работе и инновациям",
            "en": "Vice-Rector for Research and Innovation"}, "prorector", short={"uz": 'Prorektor (ilmiy ishlar)', "ru": 'Проректор (наука)', "en": 'Vice-Rector (research)'}),
    Leader("pr_moliya", "06.jpg",
           {"uz": "Xudoykulov Mamarasul Radjabovich", "ru": "Худойкулов Мамарасул Раджабович", "en": "Khudoykulov Mamarasul Radjabovich"},
           {"uz": "Moliya-iqtisod ishlari bo'yicha prorektor", "ru": "Проректор по финансово-экономическим вопросам",
            "en": "Vice-Rector for Financial and Economic Affairs"}, "prorector", short={"uz": 'Prorektor (moliya-iqtisod)', "ru": 'Проректор (финансы)', "en": 'Vice-Rector (finance)'}),
    Leader("pr_xalqaro", "07.jpg",
           {"uz": "Bulanov Ismailjon Abdulmomunovich", "ru": "Буланов Исмаилжон Абдулмомунович", "en": "Bulanov Ismailjon Abdulmomunovich"},
           {"uz": "Xalqaro hamkorlik bo'yicha prorektor", "ru": "Проректор по международному сотрудничеству",
            "en": "Vice-Rector for International Cooperation"}, "prorector", short={"uz": 'Prorektor (xalqaro hamkorlik)', "ru": 'Проректор (междунар. сотрудн.)', "en": 'Vice-Rector (international)'}),
    Leader("maslahatchi", "13.jpg",
           {"uz": "Baxriddinova Dilrabo Amanboyevna", "ru": "Бахриддинова Дилрабо Аманбоевна", "en": "Bakhriddinova Dilrabo Amanboyevna"},
           {"uz": "Xotin-qizlar masalalari bo'yicha rektor maslahatchisi", "ru": "Советник ректора по вопросам женщин и девушек",
            "en": "Rector's Advisor on Women's Affairs"}, "other", short={"uz": 'Maslahatchi (xotin-qizlar)', "ru": 'Советник (женские вопросы)', "en": "Advisor (women's affairs)"}),
    Leader("f_iqtisod", "08.jpg",
           {"uz": "Madraximova Gulasal Ro'zimboy qizi", "ru": "Мадрахимова Гуласал Рўзимбой қизи", "en": "Madrakhimova Gulasal Ro'zimboy qizi"},
           {"uz": "Iqtisodiyot fakulteti dekani", "ru": "Декан факультета экономики", "en": "Dean of the Faculty of Economics"}, "faculty", short={"uz": 'Iqtisodiyot fakulteti', "ru": 'Факультет экономики', "en": 'Faculty of Economics'}),
    Leader("f_toqimachilik", "09.jpg",
           {"uz": "Ortiqov Oybek Akbaraliyevich", "ru": "Ортиков Ойбек Акбаралиевич", "en": "Ortikov Oybek Akbaraliyevich"},
           {"uz": "To'qimachilik muhandisligi fakulteti dekani", "ru": "Декан факультета текстильного инжиниринга", "en": "Dean of the Faculty of Textile Engineering"}, "faculty", short={"uz": "To'qimachilik muhandisligi f-ti", "ru": 'Текстильный инжиниринг', "en": 'Textile Engineering'}),
    Leader("f_sanoat", "10.jpg",
           {"uz": "Patxullayev Sarvarjon Ubaydulla o'g'li", "ru": "Патхуллаев Сарварджон Убайдулла ўғли", "en": "Patkhullayev Sarvarjon Ubaydulla o'g'li"},
           {"uz": "Sanoat texnologiyalari va mexanika fakulteti dekani", "ru": "Декан факультета промышленных технологий и механики", "en": "Dean of the Faculty of Industrial Technologies and Mechanics"}, "faculty", short={"uz": 'Sanoat texn. va mexanika f-ti', "ru": 'Промышл. технологии и механика', "en": 'Industrial Tech. & Mechanics'}),
    Leader("f_dizayn", "11.jpg",
           {"uz": "Toshev Akmal Yusupovich", "ru": "Тошев Акмал Юсупович", "en": "Toshev Akmal Yusupovich"},
           {"uz": "Dizayn va texnologiyalar fakulteti dekani", "ru": "Декан факультета дизайна и технологий", "en": "Dean of the Faculty of Design and Technology"}, "faculty", short={"uz": 'Dizayn va texnologiyalar f-ti', "ru": 'Дизайн и технологии', "en": 'Design & Technology'}),
    Leader("turarjoy", "12.jpg",
           {"uz": "Abdullayev Oybek Safarovich", "ru": "Абдуллаев Ойбек Сафарович", "en": "Abdullayev Oybek Safarovich"},
           {"uz": "Talabalar turar joyi direktori", "ru": "Директор студенческого общежития", "en": "Director of Student Dormitory"}, "other", short={"uz": 'Talabalar turar joyi direktori', "ru": 'Директор общежития', "en": 'Dormitory Director'}),
    Leader("inspektor", "01.jpg",
           {"uz": "Tajibayev Aziz Raximjanovich", "ru": "Таджибаев Азиз Рахимжанович", "en": "Tajibayev Aziz Rakhimjanovich"},
           {"uz": "Profilaktika katta inspektori", "ru": "Старший инспектор по профилактике", "en": "Senior Prevention Inspector"}, "other", short={"uz": 'Profilaktika inspektori', "ru": 'Инспектор по профилактике', "en": 'Prevention Inspector'}),
]
BY_ID = {l.id: l for l in LEADERS}

from .config import TEST_MODE  # noqa: E402
if TEST_MODE:
    LEADERS.append(Leader(
        "test", "test.jpg",
        {"uz": "Test Sinov", "ru": "Тест Синов", "en": "Test Sinov"},
        {"uz": "Sinov uchun (test)", "ru": "Для проверки (тест)", "en": "For testing"}, "other",
        short={"uz": "🧪 TEST (sinov)", "ru": "🧪 ТЕСТ", "en": "🧪 TEST"}))
    BY_ID["test"] = LEADERS[-1]


# ---- adminlar o'zgartirgan ma'lumotlar (bazadan) — xotiradagi ro'yxatni joyida yangilaydi
import dataclasses  # noqa: E402
from . import config  # noqa: E402


def apply_override(row) -> None:
    """row: leader_overrides qatori (None bo'lmagan ustunlargina qo'llanadi)."""
    old = BY_ID.get(row["leader_id"])
    if not old:
        return
    kw = {}
    name = {k: row[f"name_{k}"] or old.name[k] for k in ("uz", "ru", "en")}
    post = {k: row[f"post_{k}"] or old.post[k] for k in ("uz", "ru", "en")}
    if name != old.name:
        kw["name"] = name
    if post != old.post:
        kw["post"], kw["short"] = post, dict(post)
    if row["card"]:
        kw["card"] = row["card"]
    if not kw:
        return
    new = dataclasses.replace(old, **kw)
    LEADERS[LEADERS.index(old)] = new
    BY_ID[new.id] = new


def card_path(card: str):
    """Rasm fayli: adminlar yuklagan bo'lsa data/photos, aks holda assets/cards."""
    card = card.replace("/", "").replace("\\", "")
    up = config.PHOTOS_DIR / card
    return up if up.exists() else config.CARDS_DIR / card
