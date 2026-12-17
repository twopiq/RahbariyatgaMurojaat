@extends('panel.layout')
@section('title', $s->titleIn('uz'))
@section('top')<span class="badge {{ $s->active ? 'on' : '' }}">{{ $s->active ? 'Faol' : 'Nofaol' }}</span>@endsection
@section('content')
@php($aud = ['staff' => 'Xodimlar va professor-o‘qituvchilar', 'student' => 'Talaba', 'parent' => 'Ota-ona'])
@php($ln = ['uz' => 'O‘zbekcha (yangi lotin)', 'oz' => 'Ўзбекча', 'ru' => 'Русский', 'en' => 'English'])
<p><a href="{{ route('panel.surveys') }}">← So‘rovnomalar</a></p>
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card">
  <h2>Sozlamalar · {{ $aud[$s->audience] ?? $s->audience }}</h2>
  <form method="post" action="{{ route('panel.surveys.update', $s) }}">@csrf
    @foreach ($langs as $l)
      <div class="muted" style="margin-top:6px">Nomi — {{ $ln[$l] }}</div>
      <input type="text" name="title[{{ $l }}]" value="{{ $s->title[$l] ?? '' }}" maxlength="200" @if ($l === 'uz') required @endif>
    @endforeach
    <div class="row" style="align-items:center">
      <label><input type="checkbox" name="anonymous" value="1" {{ $s->anonymous ? 'checked' : '' }}> Anonim (F.I.Sh. va telefon so‘ralmaydi va saqlanmaydi)</label>
    </div>
    <div class="row" style="align-items:center">
      <label><input type="checkbox" name="active" value="1" {{ $s->active ? 'checked' : '' }}> Saytda faol</label>
    </div>
    <div class="row"><button class="btn">Saqlash</button></div>
  </form>
  @if ($rs->isEmpty())
    <form method="post" action="{{ route('panel.surveys.delete', $s) }}" onsubmit="return confirm('So‘rovnoma o‘chirilsinmi?')" style="margin-top:8px">@csrf<button class="btn red">O‘chirish</button></form>
  @endif
</div>

<div class="card">
  <h2>Natijalar · {{ $rs->count() }} ta javob</h2>
  @forelse ($s->questions as $i => $q)
    @php($st = $stats[$q->id])
    <div style="margin:14px 0">
      <b>{{ $i + 1 }}. {{ $q->textIn('uz') }}</b> <span class="muted">({{ $q->type === 'multi' ? 'ko‘p javobli' : 'bitta javob' }}, {{ $st['answered'] }} ta javob)</span>
      @foreach ($q->options as $oi => $o)
        @php($n = $st['count'][$oi] ?? 0)@php($pc = $st['answered'] ? round($n * 100 / $st['answered']) : 0)
        <div style="display:flex;gap:8px;align-items:center;margin-top:4px">
          <div style="flex:1;position:relative;background:#f2f3f3;border-radius:6px;overflow:hidden"><div style="width:{{ $pc }}%;background:var(--soft);height:100%;position:absolute"></div><span style="position:relative;padding:3px 8px;display:block">{{ $q->optionIn($oi, 'uz') }}</span></div>
          <b style="min-width:70px;text-align:right">{{ $n }} · {{ $pc }}%</b>
        </div>
      @endforeach
      @if ($st['other'])
        <details style="margin-top:6px"><summary class="muted">Boshqa ({{ count($st['other']) }})</summary>
          @foreach ($st['other'] as $x)<div class="msg plain" style="margin-top:6px">{{ $x }}</div>@endforeach
        </details>
      @endif
    </div>
  @empty
    <div class="muted">Savollar hali yo‘q.</div>
  @endforelse
  <div class="row"><a class="btn gray" href="{{ route('panel.surveys.export', $s) }}">CSV yuklab olish</a></div>
</div>

@unless ($s->anonymous)
<div class="card">
  <h2>Javob beruvchilar</h2>
  @if ($revealed)
    <div class="warn">Shaxs ma’lumotlari ochiq (30 daqiqa). Bu harakat audit jurnaliga yozilgan.</div>
  @else
    <form method="post" action="{{ route('panel.surveys.reveal', $s) }}">@csrf
      <div class="muted" style="margin-bottom:6px">Shaxsni ko‘rish uchun sabab yozing (kamida 8 belgi). Harakat audit jurnaliga tushadi.</div>
      <input type="text" name="reason" minlength="8" maxlength="300" placeholder="Sabab" required>
      <div class="row"><button class="btn gray">Shaxsni ochish</button></div>
    </form>
  @endif
  <table style="margin-top:10px">
    <tr><th>#</th><th>F.I.Sh.</th><th>Telefon</th><th>Sana</th></tr>
    @foreach ($rs->take(200) as $x)
      <tr>
        <td>{{ $x->id }}</td>
        <td>{{ $revealed ? $x->name : \App\Services\Access::maskName((string) $x->name) }}</td>
        <td>{{ $revealed ? $x->phone : \App\Services\Access::maskPhone((string) $x->phone) }}</td>
        <td class="muted">{{ $x->created_at?->format('d.m.Y H:i') }}</td>
      </tr>
    @endforeach
  </table>
</div>
@endunless

<div class="card">
  <h2>Savollar</h2>
  @if ($rs->isNotEmpty())<div class="warn">Javoblar bor: savol turi va o‘zbekcha variantlarni o‘zgartirib, savolni o‘chirib bo‘lmaydi (natijalar buzilmasligi uchun). Matn va tarjimalarni tahrirlash mumkin.</div>@endif
  @foreach ($s->questions as $i => $q)
    <details style="margin-bottom:10px"><summary><b>{{ $i + 1 }}.</b> {{ $q->textIn('uz') }}</summary>
      @include('panel._question_form', ['action' => route('panel.surveys.q.update', [$s, $q]), 'q' => $q, 'langs' => $langs, 'ln' => $ln, 'btn' => 'Saqlash'])
      @if ($rs->isEmpty())
        <form method="post" action="{{ route('panel.surveys.q.delete', [$s, $q]) }}" onsubmit="return confirm('Savol o‘chirilsinmi?')">@csrf<button class="btn red">Savolni o‘chirish</button></form>
      @endif
    </details>
  @endforeach
  <h3 style="margin-top:18px">Yangi savol</h3>
  @include('panel._question_form', ['action' => route('panel.surveys.q.add', $s), 'q' => null, 'langs' => $langs, 'ln' => $ln, 'btn' => 'Qo‘shish'])
</div>
@endsection
