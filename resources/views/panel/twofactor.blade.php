<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Tasdiqlash — Rektorga murojaat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
@include('panel._style')
</head>
<body class="mod">
<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px">
  <div class="card" style="width:100%;max-width:380px;padding:24px;margin:0">
    <h1 style="margin-bottom:4px">Kodni kiriting</h1>
    <p class="muted" style="margin:0 0 16px">Telegram botga 6 xonali kod yuborildi. Muddati 5 daqiqa.</p>
    @if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
    @if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('panel.2fa.verify') }}">@csrf
      <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required autofocus
             style="font-size:24px;letter-spacing:.4em;text-align:center;height:48px">
      <div style="height:14px"></div>
      <button class="btn" style="width:100%;height:38px">Tasdiqlash</button>
    </form>
    <div style="display:flex;justify-content:space-between;margin-top:14px">
      <form method="post" action="{{ route('panel.2fa.resend') }}">@csrf<button class="btn gray" style="height:30px">Kodni qayta yuborish</button></form>
      <form method="post" action="{{ route('panel.2fa.cancel') }}">@csrf<button class="btn gray" style="height:30px">Bekor qilish</button></form>
    </div>
  </div>
</div>
</body>
</html>
