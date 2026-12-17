@extends('site.layout')
@section('content')
@php($kind = old('kind', 'taklif'))
<div class="card">
  <div class="tabs" role="tablist">
    <button type="button" data-tab="taklif" class="{{ $kind === 'taklif' ? 'on' : '' }}">{{ $t('tab_suggest') }}</button>
    <button type="button" data-tab="etiroz" class="{{ $kind === 'etiroz' ? 'on' : '' }}">{{ $t('tab_object') }}</button>
    <button type="button" data-tab="survey">{{ $t('tab_survey') }}</button>
  </div>

  <div id="soon" class="soon" hidden>
    <h2>{{ $t('soon_title') }}</h2>
    <div>{{ $t('soon_text') }}</div>
  </div>

  <form id="f" method="post" action="{{ route('site.submit') }}" enctype="multipart/form-data" novalidate>
    @csrf
    <input type="hidden" name="kind" id="kind" value="{{ $kind }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    @if ($errors->any())
      <div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="lbl">{{ $t('who') }}</div>
    <div class="who">
      @foreach (['staff' => 'who_staff', 'student' => 'who_student', 'parent' => 'who_parent'] as $v => $k)
        <label><input type="radio" name="who" value="{{ $v }}" {{ old('who') === $v ? 'checked' : '' }} required> {{ $t($k) }}</label>
      @endforeach
    </div>

    <label class="lbl" for="text"><span id="lt">{{ $t($kind === 'etiroz' ? 'your_object' : 'your_suggest') }}</span></label>
    <textarea id="text" name="text" maxlength="{{ $max }}" placeholder="{{ $t($kind === 'etiroz' ? 'ph_object' : 'ph_suggest') }}" required>{{ old('text') }}</textarea>
    <div class="hint">{{ $t('min_words', ['n' => $minWords]) }} ({{ $t('words_now') }}: <span id="wc">0</span>)</div>

    <div class="lbl">{{ $t('attach') }}</div>
    <div class="files">
      <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx">
      <div class="hint">{{ $t('attach_hint') }}</div>
    </div>

    <div class="lbl">{{ $t('contact') }}</div>
    <input type="text" name="name" value="{{ old('name') }}" placeholder="{{ $t('fio') }} *" maxlength="80" autocomplete="name" required>
    <div style="height:10px"></div>
    <input type="tel" name="phone" value="{{ old('phone') }}" placeholder="{{ $t('phone') }} * (+998 90 123 45 67)" maxlength="32" autocomplete="tel" required>

    <button class="btn" type="submit">{{ $t('send') }}</button>
  </form>
  <div class="links"><a href="{{ route('site.status') }}">{{ $t('status_link') }}</a></div>
</div>
<script>
(function(){
  var tabs=document.querySelectorAll('.tabs button'),f=document.getElementById('f'),soon=document.getElementById('soon'),
      kind=document.getElementById('kind'),lt=document.getElementById('lt'),ta=document.getElementById('text'),wc=document.getElementById('wc');
  var L={taklif:[<?= json_encode($t('your_suggest')) ?>,<?= json_encode($t('ph_suggest')) ?>],etiroz:[<?= json_encode($t('your_object')) ?>,<?= json_encode($t('ph_object')) ?>]};
  function show(k){
    tabs.forEach(function(b){b.classList.toggle('on',b.dataset.tab===k)});
    if(k==='survey'){f.hidden=true;soon.hidden=false;return}
    f.hidden=false;soon.hidden=true;kind.value=k;lt.textContent=L[k][0];ta.placeholder=L[k][1];
  }
  tabs.forEach(function(b){b.addEventListener('click',function(){show(b.dataset.tab)})});
  function count(){var s=ta.value.trim();wc.textContent=s?s.split(/\s+/).length:0}
  ta.addEventListener('input',count);count();
})();
</script>
@endsection
