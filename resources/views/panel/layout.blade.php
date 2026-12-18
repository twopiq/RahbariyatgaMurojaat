<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>@yield('title', 'Panel') — Rektorga murojaat</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:wght@500;600&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
@include('panel._style')
</head>
@php($isAdmin = auth()->check() && auth()->user()->isAdmin())
<body class="{{ $isAdmin ? 'adm' : 'mod' }}">
<div class="shell">
  <aside class="side">
    <div class="brand">
      <div class="logo">R</div>
      <div><div class="bt">Rektorga murojaat</div><div class="bs">{{ $isAdmin ? 'Admin paneli' : 'Maslahatchi paneli' }}</div></div>
    </div>
    @auth
    <div class="lbl">Ish</div>
    <a class="nav {{ request()->routeIs('panel.index', 'panel.show') ? 'on' : '' }}" href="{{ route('panel.index') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 13h5l1.5 3h5L16 13h5M5 5h14l2 8v6H3v-6l2-8z"/></svg>
      <span>Murojaatlar</span>
    </a>
    @if ($isAdmin)
    <a class="nav {{ request()->routeIs('panel.surveys*') ? 'on' : '' }}" href="{{ route('panel.surveys') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 20V10m7 10V4m7 16v-7"/></svg>
      <span>So‘rovnomalar</span>
    </a>
    <a class="nav {{ request()->routeIs('panel.users*') ? 'on' : '' }}" href="{{ route('panel.users') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3 19c.6-3.2 3-5 6-5s5.4 1.8 6 5M16 5.2a3 3 0 010 5.6M18 14.3c1.8.6 2.8 2.1 3 4.7"/></svg>
      <span>Foydalanuvchilar</span>
    </a>
    <a class="nav {{ request()->routeIs('panel.advisor*') ? 'on' : '' }}" href="{{ route('panel.advisor') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3A4 4 0 0011 18.7l1-1"/></svg>
      <span>Telegram ulanishi</span>
    </a>
    @endif
    <a class="nav {{ request()->routeIs('panel.security*') ? 'on' : '' }}" href="{{ route('panel.security') }}">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/></svg>
      <span>Xavfsizlik</span>
    </a>
    <div class="grow"></div>
    <form method="post" action="{{ route('panel.logout') }}">@csrf
      <button class="nav out" type="submit">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M15 12H4m0 0l3-3m-3 3l3 3M10 5h8a2 2 0 012 2v10a2 2 0 01-2 2h-8"/></svg>
        <span>Chiqish</span>
      </button>
    </form>
    @endauth
  </aside>
  <main class="main">
    <header class="top">
      <h1>@yield('heading', trim($__env->yieldContent('title', 'Panel')))</h1>
      @yield('top')
      <div class="grow"></div>
      @auth
      <div class="who">
        <div class="av">{{ collect(preg_split('/\s+/u', trim(auth()->user()->name)))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</div>
        <div><div class="wn">{{ auth()->user()->name }}</div><div class="wr">{{ $isAdmin ? 'Admin' : 'Moderator' }}</div></div>
      </div>
      @endauth
    </header>
    <div class="wrap">@yield('content')</div>
  </main>
</div>
</body>
</html>
