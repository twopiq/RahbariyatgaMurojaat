<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Kirish — Rektorga murojaat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
@include('panel._style')
<style>
body{background:var(--bg)}
.lg{display:flex;min-height:100vh}
.lg .hero{flex:0 0 48%;background:#0f4c81;color:#fff;padding:40px;display:flex;flex-direction:column;justify-content:space-between}
.lg .hero .logo{background:#fff;color:#0f4c81}
.lg .hero h2{font-size:24px;line-height:30px;max-width:420px;margin:0 0 10px}
.lg .hero p{opacity:.85;max-width:420px;margin:0}
.lg .hero small{opacity:.75}
.lg .box{flex:1;display:flex;align-items:center;justify-content:center;padding:24px}
.lg .card{width:100%;max-width:380px;padding:24px;margin:0}
.lg .card h1{margin-bottom:4px}
@media(max-width:820px){.lg .hero{display:none}}
</style>
</head>
<body class="mod">
<div class="lg">
  <div class="hero">
    <div style="display:flex;align-items:center;gap:10px"><div class="logo">R</div><b>Rektorga murojaat</b></div>
    <div><h2>Murojaatlarni bir joyda ko‘ring va javob bering</h2><p>Sayt va Telegram bot orqali kelgan taklif hamda e’tirozlar shu panelda jamlanadi.</p></div>
    <small>Toshkent to‘qimachilik va yengil sanoat instituti</small>
  </div>
  <div class="box">
    <div class="card">
      <h1>Panelga kirish</h1>
      <p class="muted" style="margin:0 0 16px">Faqat ruxsat berilgan xodimlar uchun.</p>
      @if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
      <form method="post" action="{{ route('panel.login.post') }}">@csrf
        <label>Elektron pochta</label><input type="email" name="email" value="{{ old('email') }}" required autofocus>
        <div style="height:12px"></div>
        <label>Parol</label><input type="password" name="password" required>
        <div style="height:16px"></div>
        <button class="btn" style="width:100%;height:38px">Kirish</button>
      </form>
    </div>
  </div>
</div>
</body>
</html>
