@extends('panel.layout')
@section('title', 'Xavfsizlik')
@section('content')
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card" style="max-width:560px">
  <h2>Ikki bosqichli kirish</h2>
  <p class="muted" style="margin-top:0">Parol to‘g‘ri bo‘lgach, Telegram botga 6 xonali kod keladi (5 daqiqa amal qiladi).</p>
  <p>Holat: <span class="badge {{ $user->needsTwoFactor() ? 'on' : '' }}">{{ $user->needsTwoFactor() ? 'Yoqilgan' : 'O‘chiq' }}</span>
     @if ($user->isAdmin())<span class="muted"> · admin uchun majburiy</span>@endif</p>
  <p class="muted">Telegram: {{ $user->tg_id ? 'ulangan' : 'ulanmagan' }}</p>
  @unless ($user->isAdmin())
    <form method="post" action="{{ route('panel.security.2fa') }}">@csrf
      <label>Tasdiqlash uchun parolingiz</label>
      <input type="password" name="password" required style="max-width:300px">
      <div class="row"><button class="btn {{ $user->two_factor ? 'gray' : '' }}" @disabled(! $user->two_factor && ! $user->tg_id)>{{ $user->two_factor ? 'O‘chirish' : 'Yoqish' }}</button></div>
    </form>
  @endunless
</div>
@endsection
