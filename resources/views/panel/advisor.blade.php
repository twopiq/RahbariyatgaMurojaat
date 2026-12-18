@extends('panel.layout')
@section('title', 'Telegram ulanishi')
@section('content')
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
<div class="card">
  <h3 style="margin:0 0 6px">Maslahatchi Telegram hisobi</h3>
  <div class="muted" style="margin-bottom:12px">Yangi murojaatlar va xabarlar botda shu hisobga keladi. Murojaatlar paneldagi har bir moderatorga ko‘rinadi, Telegram profili almashsa ham.</div>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-bottom:14px">
    <div><small>Holat</small><br>
      @if ($l->tg_id)<span class="badge" style="background:#dcfce7;color:#166534">● Ulangan</span> <span class="muted">ID: {{ $l->tg_id }}</span>
      @else<span class="badge" style="background:#e5e7eb;color:#374151">● Ulanmagan</span>@endif</div>
  </div>
  <label>Ulanish havolasi</label>
  @if ($link)
    <input type="text" readonly value="{{ $link }}" onclick="this.select()" style="width:100%">
    <div class="muted" style="margin-top:6px">Havolani maslahatchiga yuboring: u o‘z Telegramida ochib «Start» bosadi. Havolani ochgan hisob maslahatchi bo‘lib ulanadi, shuning uchun uni faqat maslahatchining o‘ziga bering.</div>
  @else
    <div class="err">Bot nomi sozlanmagan (.env dagi BOT_USERNAME). Havola yaratilmaydi.</div>
  @endif
</div>
<div class="card">
  <h3 style="margin:0 0 6px">Uzish va yangi havola yaratish</h3>
  <div class="muted" style="margin-bottom:12px">Eski havola darhol ishlamay qoladi, ulangan Telegram hisobi uziladi va uning bot ma‘lumotlari bazadan o‘chiriladi (profil, bot holati, xabar xaritasi). Murojaatlar va javoblar saqlanadi.</div>
  <form method="post" action="{{ route('panel.advisor.reset') }}" onsubmit="return confirm('Eski ulanish uziladi va eski profil ma‘lumotlari o‘chiriladi. Davom etasizmi?')">@csrf
    <button class="btn red">Uzish va yangi havola yaratish</button>
  </form>
</div>
@endsection
