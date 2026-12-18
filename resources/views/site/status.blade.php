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

    @forelse ($thread as $m)
      @php($mine = $m->sender === 'user')
      <div class="msg" @if (! $mine) style="background:#eef5fc;border-color:#cfe1f3" @endif>
        <b>{{ $mine ? $t('you') : $t('from_advisor') }} · {{ \App\Services\Appeals::local($m->created_at)->format('d.m.Y H:i') }}</b>{{ $m->text }}
        @foreach ($files[$m->id] ?? [] as $f)<div style="margin-top:6px"><a href="{{ $f['url'] }}">📎 {{ $f['name'] }}</a></div>@endforeach
      </div>
    @empty
    @endforelse
    @if ($thread->where('sender', 'leader')->isEmpty())<div class="hint" style="margin-top:12px">{{ $t('no_replies') }}</div>@endif

    @if (session('sent'))<div class="msg" style="border-color:#bbf7d0;background:#f0fdf4;color:var(--ok)">{{ session('sent') }}</div>@endif

    @if ($ticket->closed)
      <div class="hint" style="margin-top:14px">{{ $t('closed_note') }}</div>
    @else
      <form method="post" action="{{ route('site.comment', $ticket->track_code) }}">
        @csrf
        <div class="lbl">{{ $t('comment_title') }}</div>
        @if ($errors->has('comment'))<div class="err">{{ $errors->first('comment') }}</div>@endif
        <textarea name="comment" style="min-height:90px" maxlength="3500" placeholder="{{ $t('comment_ph') }}" required></textarea>
        <button class="btn" type="submit">{{ $t('comment_send') }}</button>
      </form>
    @endif

    @if ($tgLink)
      <a class="btn tg" href="{{ $tgLink }}" rel="noopener">{{ $t('tg_btn') }}</a>
    @elseif ($ticket->user_id)
      <div class="hint" style="margin-top:14px">✓ {{ $t('tg_linked') }}</div>
      <form method="post" action="{{ route('site.relink', $ticket->track_code) }}" onsubmit="return confirm(@js($t('relink_confirm')))">
        @csrf
        @if ($errors->has('relink'))<div class="err">{{ $errors->first('relink') }}</div>@endif
        <button class="btn" type="submit" style="margin-top:8px;background:#fff;color:inherit;border:1px solid #cfd4dc">{{ $t('relink_btn') }}</button>
      </form>
    @endif
  @endif
</div>
<div class="links"><a href="{{ route('site.index') }}">← {{ $t('back') }}</a></div>
@endsection
