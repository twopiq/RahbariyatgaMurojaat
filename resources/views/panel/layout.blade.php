<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>@yield('title', 'Panel') — Rektorga murojaat</title>
<style>
:root{--ink:#14213d;--muted:#5b6475;--line:#dde3ee;--bg:#f3f6fb;--brand:#0f4c81;--brand2:#0a3a64;--ok:#15803d;--bad:#b91c1c;--warn:#b45309}
*{box-sizing:border-box}
body{margin:0;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--brand)}
.top{background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff;padding:12px 16px}
.top .in{max-width:1100px;margin:0 auto;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
.top b{font-size:17px}.top a{color:#fff;text-decoration:none;opacity:.9}
.top form{margin-left:auto;display:flex;gap:10px;align-items:center}
.top button{background:rgba(255,255,255,.15);color:#fff;border:1px solid rgba(255,255,255,.4);border-radius:8px;padding:5px 12px;cursor:pointer;font:inherit}
.wrap{max-width:1100px;margin:0 auto;padding:18px 16px 50px}
.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;margin-bottom:14px}
h1{font-size:22px;margin:0 0 12px}h2{font-size:17px;margin:0 0 10px}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
tr:hover td{background:#fafcff}
.badge{display:inline-block;border-radius:999px;padding:1px 10px;font-size:12px;font-weight:600;background:#e8eef7;color:var(--brand)}
.badge.new{background:#fee2e2;color:var(--bad)}.badge.accepted,.badge.in_progress{background:#fef3c7;color:var(--warn)}
.badge.answered{background:#dbeafe;color:#1d4ed8}.badge.closed{background:#dcfce7;color:var(--ok)}
.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.filters select,.filters input{border:1px solid var(--line);border-radius:8px;padding:7px 9px;font:inherit;background:#fff}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.tabs a{text-decoration:none;border:1px solid var(--line);border-radius:999px;padding:3px 12px;background:#fff;color:var(--ink);font-size:13px}
.tabs a.on{background:var(--brand);color:#fff;border-color:var(--brand)}
input[type=text],input[type=email],input[type=password],textarea{width:100%;border:1px solid var(--line);border-radius:8px;padding:9px 10px;font:inherit}
textarea{min-height:110px;resize:vertical}
.btn{display:inline-block;border:0;border-radius:8px;background:var(--brand);color:#fff;padding:9px 16px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
.btn.gray{background:#64748b}.btn.green{background:var(--ok)}.btn.red{background:var(--bad)}
.flash{background:#dcfce7;border:1px solid #bbf7d0;color:var(--ok);border-radius:8px;padding:9px 12px;margin-bottom:12px}
.err{background:#fef2f2;border:1px solid #fecaca;color:var(--bad);border-radius:8px;padding:9px 12px;margin-bottom:12px}
.warn{background:#fffbeb;border:1px solid #fde68a;color:var(--warn);border-radius:8px;padding:9px 12px;margin-bottom:12px}
.msg{border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-top:8px;white-space:pre-wrap;word-break:break-word}
.msg.leader{background:#eef5fc;border-color:#cfe1f3}
.msg small{display:block;color:var(--muted);margin-bottom:3px}
.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}
.meta div small{display:block;color:var(--muted);font-size:12px}
.row{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.muted{color:var(--muted)}
.masked{letter-spacing:.1em;color:var(--muted)}
.pager{margin-top:12px}
.pager nav svg{width:18px;height:18px}
.pager nav div:first-child{display:none}
</style>
</head>
<body>
<div class="top"><div class="in">
  <b>Rektorga murojaat · panel</b>
  @auth
    <a href="{{ route('panel.index') }}">Murojaatlar</a>
    @if (auth()->user()->isAdmin())<a href="{{ route('panel.surveys') }}">So‘rovnomalar</a>@endif
    <form method="post" action="{{ route('panel.logout') }}">@csrf
      <span>{{ auth()->user()->name }} ({{ auth()->user()->role }})</span><button>Chiqish</button>
    </form>
  @endauth
</div></div>
<div class="wrap">@yield('content')</div>
</body>
</html>
