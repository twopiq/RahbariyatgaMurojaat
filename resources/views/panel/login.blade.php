@extends('panel.layout')
@section('title', 'Kirish')
@section('content')
<div class="card" style="max-width:380px;margin:40px auto">
  <h1>Kirish</h1>
  @if ($errors->any())<div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
  <form method="post" action="{{ route('panel.login.post') }}">@csrf
    <label>Email</label><input type="email" name="email" value="{{ old('email') }}" required autofocus>
    <div style="height:10px"></div>
    <label>Parol</label><input type="password" name="password" required>
    <div style="height:14px"></div>
    <button class="btn" style="width:100%">Kirish</button>
  </form>
</div>
@endsection
