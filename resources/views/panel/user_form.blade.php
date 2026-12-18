@extends('panel.layout')
@php($isNew = ! $u->exists)
@section('title', $isNew ? 'Yangi foydalanuvchi' : $u->name)
@section('top')
  <a class="btn gray" href="{{ route('panel.users') }}">← Ro‘yxat</a>
@endsection
@section('content')
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if (session('newpass'))
  <div class="warn">
    <b>Vaqtinchalik parol</b> (faqat hozir ko‘rinadi, saqlanmaydi): <code style="font-size:16px;user-select:all">{{ session('newpass') }}</code>
    <div class="muted" style="margin-top:4px">Uni foydalanuvchiga xavfsiz yo‘l bilan uzating. Kirgach, u paroldan keyin Telegram kodini ham kiritadi (agar 2 bosqichli kirish yoqilgan bo‘lsa).</div>
  </div>
@endif
<div class="card">
  <form method="post" action="{{ $isNew ? route('panel.users.store') : route('panel.users.update', $u) }}">@csrf
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
      <div><label>F.I.Sh.</label><input type="text" name="name" value="{{ old('name', $u->name) }}" required></div>
      <div><label>Email (kirish uchun login)</label><input type="email" name="email" value="{{ old('email', $u->email) }}" required></div>
      <div><label>Rol</label>
        <select name="role" style="width:100%">
          <option value="moderator" @selected(old('role', $u->role) === 'moderator')>Moderator (maslahatchi)</option>
          <option value="admin" @selected(old('role', $u->role) === 'admin')>Admin</option>
        </select></div>
      <div><label>Telegram ID</label><input type="text" name="tg_id" inputmode="numeric" value="{{ old('tg_id', $u->tg_id) }}" placeholder="masalan, 1114636366">
        <div class="muted" style="font-size:12px;margin-top:3px">Maslahatchi uchun murojaatlar shu hisobga bog‘lanadi. Kirish kodi ham shu yerga keladi. Admin uchun majburiy. Foydalanuvchi botga avval /start bosgan bo‘lishi kerak.</div></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:14px;font-weight:500">
      <input type="checkbox" name="two_factor" value="1" @checked(old('two_factor', $u->two_factor))> Ikki bosqichli kirish (Telegram kodi) <span class="muted" style="font-weight:400">— adminlar uchun doim majburiy</span>
    </label>
    <div class="row"><button class="btn">{{ $isNew ? 'Yaratish va parol olish' : 'Saqlash' }}</button></div>
    @if ($isNew)<div class="muted" style="margin-top:8px">Parol tizim tomonidan tasodifiy yaratiladi va yaratilgandan keyin bir marta ko‘rsatiladi.</div>@endif
  </form>
</div>

@unless ($isNew)
<div class="card">
  <h2>Amallar</h2>
  <div class="meta" style="margin-bottom:12px">
    <div><small>Holat</small><span class="badge {{ $u->active ? 'on' : 'closed' }}">{{ $u->active ? 'Faol' : 'Bloklangan' }}</span></div>
    <div><small>Oxirgi kirish</small>{{ $u->last_login_at ? $u->last_login_at->timezone('Asia/Tashkent')->format('d.m.Y H:i') : 'Hali kirmagan' }}</div>
    <div><small>Yaratilgan</small>{{ $u->created_at?->timezone('Asia/Tashkent')->format('d.m.Y') }}</div>
  </div>
  <div class="row">
    <form method="post" action="{{ route('panel.users.password', $u) }}" onsubmit="return confirm('Yangi parol yaratilsinmi? Eskisi ishlamay qoladi.')">@csrf
      <button class="btn gray">Parolni tiklash</button></form>
    @if (! $u->isAdmin() && $u->two_factor)
    <form method="post" action="{{ route('panel.users.2fa', $u) }}" onsubmit="return confirm('Ikki bosqichli kirish o‘chirilsinmi?')">@csrf
      <button class="btn gray">2 bosqichli kirishni o‘chirish</button></form>
    @endif
    @if ($u->id !== auth()->id())
    <form method="post" action="{{ route('panel.users.toggle', $u) }}">@csrf
      <button class="btn {{ $u->active ? 'red' : 'green' }}">{{ $u->active ? 'Bloklash' : 'Faollashtirish' }}</button></form>
    <form method="post" action="{{ route('panel.users.delete', $u) }}" onsubmit="return confirm('{{ $u->name }} butunlay o‘chirilsinmi? Bu amalni qaytarib bo‘lmaydi (audit tarixi saqlanadi).')">@csrf
      <button class="btn red">O‘chirish</button></form>
    @endif
  </div>
  @if ($lastAdmin ?? false)<div class="muted" style="margin-top:10px">Bu — oxirgi faol admin: uni bloklab, o‘chirib yoki roli pasaytirib bo‘lmaydi.</div>@endif
  <div class="muted" style="margin-top:10px">Bloklangan foydalanuvchi panelga kira olmaydi, ochiq sessiyasi ham yopiladi. Murojaatlar tarixi saqlanadi.</div>
</div>
@endunless
@endsection
