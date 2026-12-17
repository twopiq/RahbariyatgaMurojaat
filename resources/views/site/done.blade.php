@extends('site.layout')
@section('content')
<div class="card">
  <h2 style="margin:0 0 6px;color:var(--ok)">✓ {{ $t('done_title') }}</h2>
  <div>{{ $t('done_text') }}</div>
  <div class="lbl">{{ $t('your_number') }}</div>
  <div class="code">{{ $ticket->track_code }}</div>
  <div class="hint">{{ $t('keep_number') }}</div>
</div>
@if ($tgLink)
<div class="card">
  <h3 style="margin:0 0 6px">{{ $t('tg_title') }}</h3>
  <div>{{ $t('tg_text') }}</div>
  <a class="btn tg" href="{{ $tgLink }}" rel="noopener">{{ $t('tg_btn') }}</a>
</div>
@endif
<div class="links">
  <a href="{{ route('site.status') }}">{{ $t('status_link') }}</a> ·
  <a href="{{ route('site.index') }}">{{ $t('new') }}</a>
</div>
@endsection
