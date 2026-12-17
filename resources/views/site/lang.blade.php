<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Rektorga murojaat</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:linear-gradient(135deg,#0f4c81,#0a3a64);color:#fff;padding:16px}
.box{width:100%;max-width:420px;text-align:center}
small{letter-spacing:.08em;text-transform:uppercase;opacity:.8;font-size:12px}
h1{margin:8px 0 22px;font-size:24px;line-height:1.25}
a{display:block;background:#fff;color:#0f4c81;text-decoration:none;font-weight:600;border-radius:12px;padding:15px;margin-top:10px}
a:hover{background:#eef5fc}
p{opacity:.85;font-size:14px;margin-top:20px}
</style>
</head>
<body><div class="box">
  <small>Toshkent to'qimachilik va yengil sanoat instituti</small>
  <h1>Rektorga murojaat<br>Ректорга мурожаат<br>Обращение к ректору</h1>
  @foreach ($names as $code => $name)
    <a href="?lang={{ $code }}">{{ $name }}</a>
  @endforeach
  <p>Tilni tanlang · Тилни танланг · Выберите язык · Choose language</p>
</div></body>
</html>
