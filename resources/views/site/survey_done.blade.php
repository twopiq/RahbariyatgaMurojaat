@extends('site.layout')
@section('content')
<div class="card">
  <h2 style="margin:0 0 6px;color:var(--ok)">✓ {{ $t('survey_done_title') }}</h2>
  <div>{{ $t('survey_done_text') }}</div>
</div>
<div class="links"><a href="{{ route('site.index') }}">← {{ $t('back') }}</a></div>
@endsection
