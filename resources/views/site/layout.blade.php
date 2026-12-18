<!DOCTYPE html>
<html lang="{{ $lang === 'oz' ? 'uz-Cyrl' : $lang }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $t('title') }} — {{ $t('inst') }}</title>
<style>
:root{--ink:#14213d;--muted:#5b6475;--line:#dde3ee;--bg:#f3f6fb;--brand:#0f4c81;--brand2:#0a3a64;--accent:#d97706;--ok:#15803d;--bad:#b91c1c}
*{box-sizing:border-box}
body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
.wrap{max-width:640px;margin:0 auto;padding:0 16px 40px}
header{background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff;padding:22px 16px 56px}
header .in{max-width:640px;margin:0 auto}
header small{display:block;letter-spacing:.08em;text-transform:uppercase;opacity:.8;font-size:12px}
header h1{margin:6px 0 4px;font-size:26px;line-height:1.2}
header p{margin:0;opacity:.9;font-size:14px}
.langs{display:flex;gap:6px;flex-wrap:wrap;margin-top:14px}
.langs a{color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.4);border-radius:999px;padding:3px 12px;font-size:13px}
.langs a.on{background:#fff;color:var(--brand);font-weight:600}
.card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;margin-top:-36px;box-shadow:0 6px 24px rgba(20,33,61,.07)}
.card + .card{margin-top:16px}
.tabs{display:flex;gap:6px;border-bottom:1px solid var(--line);margin:-4px -4px 18px}
.tabs button{flex:1;border:0;background:none;padding:12px 6px;font:inherit;font-weight:600;color:var(--muted);cursor:pointer;border-bottom:3px solid transparent}
.tabs button.on{color:var(--brand);border-bottom-color:var(--brand)}
label.lbl,.lbl{display:block;font-weight:600;margin:16px 0 6px}
.who{display:grid;gap:8px}
.who label{display:flex;gap:10px;align-items:center;border:1px solid var(--line);border-radius:10px;padding:10px 12px;cursor:pointer}
.who input{accent-color:var(--brand)}
.who label:has(input:checked){border-color:var(--brand);background:#eef5fc}
textarea,input[type=text],input[type=tel]{width:100%;border:1px solid var(--line);border-radius:10px;padding:11px 12px;font:inherit;background:#fff}
textarea{min-height:150px;resize:vertical}
textarea:focus,input:focus{outline:2px solid #9cc4ea;border-color:var(--brand)}
.hint{color:var(--muted);font-size:13px;margin-top:4px}
.promise{display:flex;gap:12px;align-items:flex-start;margin-top:16px;background:#fff;border:1px solid var(--line);border-left:4px solid var(--accent);border-radius:12px;padding:14px 16px}
.promise svg{width:26px;height:26px;flex:none;fill:none;stroke:var(--accent);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;margin-top:1px}
.promise b{display:block;color:var(--brand);font-size:15px}
.promise span{display:block;color:var(--muted);font-size:13.5px;margin-top:2px}
.files{border:1px dashed #b6c2d6;border-radius:10px;padding:12px;background:#fafcff}
.btn{display:inline-block;width:100%;border:0;border-radius:10px;background:var(--brand);color:#fff;padding:13px 18px;font:inherit;font-weight:600;cursor:pointer;text-align:center;text-decoration:none;margin-top:20px}
.btn:hover{background:var(--brand2)}
.btn.tg{background:#229ed9}
.btn.line{background:#fff;color:var(--brand);border:1px solid var(--brand)}
.err{background:#fef2f2;border:1px solid #fecaca;color:var(--bad);border-radius:10px;padding:10px 12px;margin-bottom:12px;font-size:14px}
.err div+div{margin-top:4px}
.hp{position:absolute;left:-9999px;height:0;overflow:hidden}
.code{font:700 30px/1.2 ui-monospace,Menlo,Consolas,monospace;letter-spacing:.14em;color:var(--brand);background:#eef5fc;border-radius:10px;padding:12px;text-align:center;margin:10px 0}
.badge{display:inline-block;border-radius:999px;padding:2px 12px;font-size:13px;font-weight:600}
.badge.open{background:#fef3c7;color:#92400e}.badge.closed{background:#dcfce7;color:var(--ok)}
.msg{border:1px solid var(--line);border-radius:10px;padding:12px;margin-top:10px;white-space:pre-wrap;word-break:break-word}
.msg b{display:block;font-size:13px;color:var(--muted);margin-bottom:4px;font-weight:600}
.sv .q{border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin:14px 0;min-inline-size:0}
.sv legend{font-size:12px;color:var(--brand);font-weight:600;padding:0 6px}
.sv .qt{font-weight:600;margin-bottom:8px}
.sv .opt{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);border-radius:10px;padding:9px 12px;margin-top:7px;cursor:pointer}
.sv .opt input{margin-top:3px;accent-color:var(--brand)}
.sv .opt:has(input:checked){border-color:var(--brand);background:#eef5fc}
.sv .otx{margin-top:8px}
.prog{display:flex;align-items:center;gap:10px;margin:10px 0}
.prog .bar{flex:1;height:6px;border-radius:99px;background:var(--line);overflow:hidden}
.prog .bar i{display:block;height:100%;width:0;background:var(--brand);transition:width .2s}
.prog .pn{font-size:13px;color:var(--muted);min-width:44px;text-align:right}
.btn:disabled{opacity:.45;cursor:not-allowed}
.soon{text-align:center;padding:30px 10px;color:var(--muted)}
.soon h2{margin:0 0 6px;color:var(--ink)}
.links{text-align:center;margin-top:18px;font-size:14px}
.links a{color:var(--brand)}
footer{text-align:center;color:var(--muted);font-size:13px;margin-top:24px}
</style>
</head>
<body>
<header><div class="in">
  <small>{{ $t('inst') }}</small>
  <h1>{{ $t('title') }}</h1>
  <p>{{ $t('subtitle') }}</p>
  <div class="langs">
    @foreach (\App\Support\Site::names() as $code => $name)
      <a href="?lang={{ $code }}" class="{{ $lang === $code ? 'on' : '' }}">{{ $name }}</a>
    @endforeach
  </div>
</div></header>
<div class="wrap">
  @yield('content')
  <footer>{{ $t('inst') }}</footer>
</div>
@include('site._snow')
</body>
</html>
