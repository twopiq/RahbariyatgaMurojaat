@extends('panel.layout')
@section('title', 'So‘rovnomalar')
@section('content')
@if (session('ok'))<div class="flash">{{ session('ok') }}</div>@endif
@if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@php($aud = ['staff' => 'Xodimlar va professor-o‘qituvchilar', 'student' => 'Talaba', 'parent' => 'Ota-ona'])
<div class="card flush">
<table>
  <tr><th>#</th><th>Kim uchun</th><th>Nomi</th><th>Savollar</th><th>Javoblar</th><th>Anonim</th><th>Holat</th></tr>
  @foreach ($surveys as $s)
    <tr>
      <td><a href="{{ route('panel.surveys.show', $s) }}"><b>#{{ $s->id }}</b></a></td>
      <td>{{ $aud[$s->audience] ?? $s->audience }}</td>
      <td><a href="{{ route('panel.surveys.show', $s) }}">{{ $s->titleIn('uz') }}</a></td>
      <td>{{ $s->questions_count }}</td>
      <td>{{ $s->responses_count }}</td>
      <td>{{ $s->anonymous ? 'Ha' : 'Yo‘q' }}</td>
      <td><span class="badge {{ $s->active ? 'on' : '' }}">{{ $s->active ? 'Faol' : 'Nofaol' }}</span></td>
    </tr>
  @endforeach
</table>
</div>
<div class="card">
  <h2>Yangi so‘rovnoma</h2>
  <form method="post" action="{{ route('panel.surveys.store') }}">@csrf
    <select name="audience" style="margin-bottom:8px">
      @foreach ($aud as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
    </select>
    <input type="text" name="title[uz]" placeholder="Nomi (o‘zbekcha)" required>
    <div class="muted" style="margin:6px 0">Saytda har bir toifa uchun eng oxirgi <b>faol</b> so‘rovnoma ko‘rsatiladi.</div>
    <button class="btn">Yaratish</button>
  </form>
</div>
@endsection
