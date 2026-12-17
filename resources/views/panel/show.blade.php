@extends('panel.layout')
@section('title', 'Murojaat #'.$t->id)
@section('top')<span class="badge {{ $t->state }}">{{ \App\Http\Controllers\PanelController::STATE_LABEL[$t->state] ?? $t->state }}</span>@endsection
@section('content')
@php($L = \App\Http\Controllers\PanelController::STATE_LABEL)
@php($K = \App\Http\Controllers\PanelController::KIND_LABEL)
<p style="margin:0 0 12px"><a href="{{ route('panel.index') }}">← Murojaatlar ro'yxati</a></p>
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card"><div class="meta">
  <div><small>Tur</small>{{ $K[$t->kind] ?? 'Rahbarga' }}</div>
  <div><small>Manba</small>{{ $t->source === 'web' ? 'Sayt' : 'Bot' }}{{ $t->source_qr ? ' · QR: '.$t->source_qr : '' }}</div>
  <div><small>Toifa</small>{{ \App\Support\I18n::status('uz')[$t->status] ?? $t->status }}</div>
  <div><small>Yuborilgan</small>{{ \App\Services\Appeals::local($t->created_at)->format('d.m.Y H:i') }}</div>
  <div><small>Kuzatuv kodi</small>{{ $t->track_code ?: '—' }}</div>
  <div><small>Murojaatchi</small>@if ($full){{ $t->name }}<br>{{ $t->phone }}@else<span class="masked">{{ \App\Services\Access::maskName($t->name) }}</span>@endif</div>
</div></div>

@if (! $full)
  <div class="card">
    <h2>🔒 Matn va murojaatchi shaxsi yopiq</h2>
    <p class="muted">Bu murojaat maslahatchiga yo'llangan. Admin matnni faqat zarurat bo'lganda, sababini yozib ochadi. Bu harakat audit jurnaliga yoziladi.</p>
    @if ($user->isAdmin())
      <form method="post" action="{{ route('panel.reveal', $t) }}">@csrf
        <input type="text" name="reason" placeholder="Sabab (kamida 8 belgi)" required minlength="8">
        <div class="row"><button class="btn red">Ochish ({{ \App\Services\Access::REVEAL_MINUTES }} daqiqaga)</button></div>
      </form>
    @endif
  </div>
@else
  <div class="card">
    <h2>Yozishma</h2>
    <div class="msgs">
    @foreach ($messages as $m)
      <div class="msg {{ $m->sender === 'leader' ? 'leader' : '' }}">
        <small>{{ $m->sender === 'leader' ? 'Moderator' : 'Murojaatchi' }} · {{ \App\Services\Appeals::local($m->created_at)->format('d.m.Y H:i') }}{{ $m->sender === 'user' && ! $m->delivered ? ' · ⚠️ Telegramga yetkazilmagan' : '' }}</small>
        @if ($m->text){{ $m->text }}@else<span class="muted">📎 (Telegramdagi fayl / rasm / ovoz: botda ko'ring)</span>@endif
        @foreach ($files[$m->id] ?? [] as $f)<div><a class="file" href="{{ route('panel.file', $f) }}">📎 {{ $f->name }} · {{ round($f->size / 1024) }} KB</a></div>@endforeach
      </div>
    @endforeach
    @if (isset($files[0]))
      <div class="msg plain"><small>Murojaatchi biriktirgan fayllar</small>
      @foreach ($files[0] as $f)<div><a class="file" href="{{ route('panel.file', $f) }}">📎 {{ $f->name }} · {{ round($f->size / 1024) }} KB</a></div>@endforeach</div>
    @endif
    </div>
  </div>

  <div class="card">
    <div class="row" style="margin:0 0 10px">
      @if ($t->state === 'new')<form method="post" action="{{ route('panel.accept', $t) }}">@csrf<button class="btn green">✅ Qabul qilish</button></form>@endif
      @if ($t->closed)<form method="post" action="{{ route('panel.reopen', $t) }}">@csrf<button class="btn gray">Qayta ochish</button></form>
      @else<form method="post" action="{{ route('panel.close', $t) }}" onsubmit="return confirm('Murojaat yopilsinmi?')">@csrf<button class="btn gray">Yopish</button></form>@endif
    </div>
    @unless ($t->closed)
      <form method="post" action="{{ route('panel.reply', $t) }}" enctype="multipart/form-data">@csrf
        <h2>Javob yozish</h2>
        @if ($t->source === 'web' && ! $t->user_id)<div class="muted" style="margin-bottom:8px">Murojaatchi Telegramga ulanmagan: javob saytdagi holat sahifasida ko'rinadi.</div>@endif
        <textarea name="text" required placeholder="Javob matni">{{ old('text') }}</textarea>
        <div style="margin-top:8px"><input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx"> <span class="muted">3 tagacha, 10 MB gacha</span></div>
        <div class="row"><button class="btn">Javobni yuborish</button></div>
      </form>
    @endunless
  </div>

  <div class="card internal">
    <h2>Ichki izohlar <span class="muted" style="font-weight:400">(murojaatchiga ko'rinmaydi)</span></h2>
    @forelse ($t->notes as $n)<div class="msg plain" style="margin-top:8px"><small>{{ $n->user?->name }} · {{ \App\Services\Appeals::local($n->created_at)->format('d.m.Y H:i') }}</small>{{ $n->body }}</div>@empty<div class="muted">Izoh yo'q.</div>@endforelse
    <form method="post" action="{{ route('panel.note', $t) }}" style="margin-top:10px">@csrf
      <textarea name="body" style="min-height:70px" placeholder="Ichki izoh" required></textarea>
      <div class="row"><button class="btn gray">Izoh qo'shish</button></div>
    </form>
  </div>
@endif
@endsection
