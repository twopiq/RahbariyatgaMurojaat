@extends('panel.layout')
@section('title', 'Foydalanuvchilar')
@section('top')
  <a class="btn" href="{{ route('panel.users.create') }}">+ Yangi foydalanuvchi</a>
@endsection
@section('content')
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="tabs">
  <a class="{{ empty($f['st']) && empty($f['role']) ? 'on' : '' }}" href="{{ route('panel.users') }}">Hammasi · {{ $total }}</a>
  <a class="{{ ($f['role'] ?? '') === 'admin' ? 'on' : '' }}" href="{{ route('panel.users', ['role' => 'admin']) }}">Adminlar · {{ $admins }}</a>
  <a class="{{ ($f['role'] ?? '') === 'moderator' ? 'on' : '' }}" href="{{ route('panel.users', ['role' => 'moderator']) }}">Moderatorlar · {{ $total - $admins }}</a>
  <a class="{{ ($f['st'] ?? '') === 'blocked' ? 'on' : '' }}" href="{{ route('panel.users', ['st' => 'blocked']) }}">Bloklangan · {{ $blocked }}</a>
</div>
<form class="filters" method="get">
  <input type="text" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Ism yoki email bo‘yicha qidirish">
  <select name="role"><option value="">Barcha rollar</option><option value="admin" @selected(($f['role'] ?? '') === 'admin')>Admin</option><option value="moderator" @selected(($f['role'] ?? '') === 'moderator')>Moderator</option></select>
  <select name="st"><option value="">Barcha holat</option><option value="active" @selected(($f['st'] ?? '') === 'active')>Faol</option><option value="blocked" @selected(($f['st'] ?? '') === 'blocked')>Bloklangan</option></select>
  <button class="btn gray">Qidirish</button>
</form>
<div class="card flush">
<table>
  <tr><th>Foydalanuvchi</th><th>Rol</th><th>Telegram</th><th>2 bosqichli kirish</th><th>Oxirgi kirish</th><th>Holat</th></tr>
  @forelse ($users as $u)
    <tr>
      <td><a href="{{ route('panel.users.edit', $u) }}"><b>{{ $u->name }}</b></a>
        <div class="muted" style="font-size:12px">{{ $u->email }}</div></td>
      <td>{{ $u->isAdmin() ? 'Admin' : 'Moderator' }}</td>
      <td>{{ $u->tg_id ?: '—' }}</td>
      <td>{{ $u->needsTwoFactor() ? ($u->isAdmin() ? 'Majburiy' : 'Yoqilgan') : 'O‘chiq' }}</td>
      <td>{{ $u->last_login_at ? $u->last_login_at->timezone('Asia/Tashkent')->format('d.m.Y H:i') : 'Hali kirmagan' }}</td>
      <td><span class="badge {{ $u->active ? 'on' : 'closed' }}">{{ $u->active ? 'Faol' : 'Bloklangan' }}</span></td>
    </tr>
  @empty
    <tr><td colspan="6" class="muted">Hech narsa topilmadi.</td></tr>
  @endforelse
</table>
</div>
@if ($users->hasPages())
<div class="pager row">
  @if (! $users->onFirstPage())<a class="btn gray" href="{{ $users->previousPageUrl() }}">← Oldingi</a>@endif
  <span class="muted" style="align-self:center">{{ $users->currentPage() }} / {{ $users->lastPage() }}</span>
  @if ($users->hasMorePages())<a class="btn gray" href="{{ $users->nextPageUrl() }}">Keyingi →</a>@endif
</div>
@endif
@endsection
