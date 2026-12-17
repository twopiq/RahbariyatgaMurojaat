@extends('panel.layout')
@section('title', 'Murojaatlar')
@section('content')
@php($L = \App\Http\Controllers\PanelController::STATE_LABEL)
@php($K = \App\Http\Controllers\PanelController::KIND_LABEL)
<h1>Murojaatlar</h1>
@if ($undelivered)<div class="warn">⚠️ Telegramga yetkazilmagan xabarlar: <b>{{ $undelivered }}</b>. Bot ishlayaptimi va maslahatchi ulanganmi, tekshiring.</div>@endif

<div class="tabs">
  <a href="{{ route('panel.index') }}" class="{{ empty($f['state']) ? 'on' : '' }}">Hammasi ({{ $counts->sum() }})</a>
  @foreach ($L as $k => $name)
    <a href="{{ route('panel.index', ['state' => $k] + $f) }}" class="{{ ($f['state'] ?? '') === $k ? 'on' : '' }}">{{ $name }} ({{ $counts[$k] ?? 0 }})</a>
  @endforeach
</div>

<form class="filters" method="get">
  @if (! empty($f['state']))<input type="hidden" name="state" value="{{ $f['state'] }}">@endif
  <input type="text" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Raqam yoki kuzatuv kodi">
  <select name="kind"><option value="">Tur: hammasi</option>@foreach ($K as $k => $n)<option value="{{ $k }}" @selected(($f['kind'] ?? '') === $k)>{{ $n }}</option>@endforeach</select>
  <select name="src"><option value="">Manba: hammasi</option><option value="web" @selected(($f['src'] ?? '') === 'web')>Sayt</option><option value="bot" @selected(($f['src'] ?? '') === 'bot')>Bot</option></select>
  <input type="date" name="from" value="{{ $f['from'] ?? '' }}"><input type="date" name="to" value="{{ $f['to'] ?? '' }}">
  <button class="btn">Qidirish</button>
</form>

<div class="card" style="padding:4px 10px">
<table>
  <tr><th>#</th><th>Tur</th><th>Holat</th><th>Murojaatchi</th><th>Toifa</th><th>Manba</th><th>Sana</th></tr>
  @forelse ($tickets as $t)
    @php($full = \App\Services\Access::canSeeContent($user, $t))
    <tr>
      <td><a href="{{ route('panel.show', $t) }}"><b>#{{ $t->id }}</b></a></td>
      <td>{{ $K[$t->kind] ?? 'Rahbarga' }}</td>
      <td><span class="badge {{ $t->state }}">{{ $L[$t->state] ?? $t->state }}</span></td>
      <td>@if ($full){{ $t->name }}<div class="muted">{{ $t->phone }}</div>@else<span class="masked">{{ \App\Services\Access::maskName($t->name) }}</span>@endif</td>
      <td>{{ \App\Support\I18n::status('uz')[$t->status] ?? $t->status }}</td>
      <td>{{ $t->source === 'web' ? 'Sayt' : 'Bot' }}</td>
      <td>{{ \App\Services\Appeals::local($t->created_at)->format('d.m.Y H:i') }}</td>
    </tr>
  @empty
    <tr><td colspan="7" class="muted">Murojaat yo'q.</td></tr>
  @endforelse
</table>
</div>
<div class="row" style="justify-content:space-between;align-items:center">
  <span class="muted">{{ $tickets->total() }} ta · {{ $tickets->currentPage() }}/{{ $tickets->lastPage() }}</span>
  <span>
    @if ($tickets->previousPageUrl())<a class="btn gray" href="{{ $tickets->previousPageUrl() }}">← Oldingi</a>@endif
    @if ($tickets->nextPageUrl())<a class="btn gray" href="{{ $tickets->nextPageUrl() }}">Keyingi →</a>@endif
  </span>
</div>
@endsection
