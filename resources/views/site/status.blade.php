@extends('site.layout')
@section('content')
<div class="card">
  <h2 style="margin:0 0 4px">{{ $t('status_title') }}</h2>
  @if ($error)<div class="err" style="margin-top:12px">{{ $error }}</div>@endif

  @if (! $ticket)
    <form method="post" action="{{ route('site.status') }}">
      @csrf
      <div class="lbl">{{ $t('your_number') }}</div>
      <input type="text" name="code" value="{{ $code ?? '' }}" placeholder="ABCD2345" maxlength="12" autocapitalize="characters" required>
      <div style="height:10px"></div>
      <input type="tel" name="phone" placeholder="{{ $t('phone') }} (+998 90 123 45 67)" maxlength="32" required>
      <button class="btn" type="submit">{{ $t('status_check') }}</button>
    </form>
  @else
    <div style="margin-top:8px">
      <span class="code" style="display:inline-block;font-size:20px;padding:6px 14px;margin:0">{{ $ticket->track_code }}</span>
      <span class="badge {{ $ticket->closed ? 'closed' : 'open' }}">{{ $t($ticket->closed ? 'status_closed' : 'status_open') }}</span>
    </div>
    <div class="hint">{{ $t('sent_at') }}: {{ \App\Services\Appeals::local($ticket->created_at)->format('d.m.Y H:i') }} · {{ $t($ticket->kind === 'etiroz' ? 'kind_object' : 'kind_suggest') }}</div>

    @if ($first)<div class="msg"><b>{{ $t('your_text') }}</b>{{ $first->text }}</div>@endif

    <div class="lbl">{{ $t('replies') }}</div>
    @forelse ($replies as $r)
      <div class="msg"><b>{{ $t('from_advisor') }} · {{ \App\Services\Appeals::local($r->created_at)->format('d.m.Y H:i') }}</b>{{ $r->text }}</div>
    @empty
      <div class="hint">{{ $t('no_replies') }}</div>
    @endforelse

    @if ($tgLink)
      <a class="btn tg" href="{{ $tgLink }}" rel="noopener">{{ $t('tg_btn') }}</a>
    @elseif ($ticket->user_id)
      <div class="hint" style="margin-top:14px">✓ {{ $t('tg_linked') }}</div>
    @endif
  @endif
</div>
<div class="links"><a href="{{ route('site.index') }}">← {{ $t('back') }}</a></div>
@endsection
