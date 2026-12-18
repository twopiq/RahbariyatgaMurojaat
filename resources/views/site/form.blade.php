@extends('site.layout')
@section('content')
@php($kind = old('kind', 'taklif'))
<div class="card">
  <div class="tabs" role="tablist">
    <button type="button" data-tab="taklif" class="{{ $kind === 'taklif' ? 'on' : '' }}">{{ $t('tab_suggest') }}</button>
    <button type="button" data-tab="etiroz" class="{{ $kind === 'etiroz' ? 'on' : '' }}">{{ $t('tab_object') }}</button>
    <button type="button" data-tab="survey">{{ $t('tab_survey') }}</button>
  </div>

  <div id="whobox">
    <div class="lbl">{{ $t('who') }}</div>
    <div class="who">
      @foreach (['staff' => 'who_staff', 'student' => 'who_student', 'parent' => 'who_parent'] as $v => $k)
        <label><input type="radio" name="who_pick" value="{{ $v }}" {{ (old('who') ?: $openSurvey) === $v ? 'checked' : '' }}> {{ $t($k) }}</label>
      @endforeach
    </div>
  </div>

  <div id="surveys" hidden>
    <div id="sv-pick" class="hint" style="margin-top:14px">{{ $t('survey_pick') }}</div>
    @foreach (['staff', 'student', 'parent'] as $aud)
      @php($sv = $surveys[$aud] ?? null)
      <div class="sv" data-who="{{ $aud }}" hidden>
      @if (! $sv || $sv->questions->isEmpty())
        <div class="soon"><div>{{ $t('survey_empty') }}</div></div>
      @else
        <form method="post" action="{{ route('site.survey', $sv) }}" novalidate class="svf" data-total="{{ $sv->questions->count() }}">
          @csrf
          <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
          <h3 style="margin:16px 0 4px">{{ $sv->titleIn($lang) }}</h3>
          @if ($errors->has('survey') && $openSurvey === $aud)<div class="err">{{ $errors->first('survey') }}</div>@endif
          @if ($sv->anonymous)<div class="hint">{{ $t('survey_anon') }}</div>@endif
          <div class="prog"><div class="bar"><i></i></div><span class="pn">0 / {{ $sv->questions->count() }}</span></div>
          @foreach ($sv->questions as $i => $q)
            <fieldset class="q" data-q="{{ $q->id }}" data-type="{{ $q->type }}">
              <legend>{{ $t('q_n', ['n' => $i + 1]) }} · {{ $t($q->type === 'multi' ? 'q_multi' : 'q_single') }}</legend>
              <div class="qt">{{ $q->textIn($lang) }}</div>
              @foreach ($q->options as $oi => $_)
                <label class="opt"><input type="{{ $q->type === 'multi' ? 'checkbox' : 'radio' }}" name="a[{{ $q->id }}]{{ $q->type === 'multi' ? '[]' : '' }}" value="{{ $oi }}"> <span>{{ $q->optionIn($oi, $lang) }}</span></label>
              @endforeach
              @if ($q->other)
                <label class="opt"><input type="{{ $q->type === 'multi' ? 'checkbox' : 'radio' }}" name="a[{{ $q->id }}]{{ $q->type === 'multi' ? '[]' : '' }}" value="other" class="oth"> <span>{{ $t('other') }}</span></label>
                <input type="text" class="otx" name="o[{{ $q->id }}]" maxlength="500" placeholder="{{ $t('other_ph') }}" hidden>
              @endif
            </fieldset>
          @endforeach
          @unless ($sv->anonymous)
            <div class="lbl">{{ $t('contact') }}</div>
            <input type="text" name="name" placeholder="{{ $t('fio') }} *" maxlength="80" autocomplete="name" required>
            <div style="height:10px"></div>
            <input type="tel" name="phone" placeholder="{{ $t('phone') }} * (+998 90 123 45 67)" maxlength="32" autocomplete="tel" required>
          @endunless
          <button class="btn svsend" type="submit" disabled>{{ $t('send') }}</button>
        </form>
      @endif
      </div>
    @endforeach
  </div>

  <form id="f" method="post" action="{{ route('site.submit') }}" enctype="multipart/form-data" novalidate>
    @csrf
    <input type="hidden" name="kind" id="kind" value="{{ $kind }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    @if ($errors->any())
      <div class="err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <input type="hidden" name="who" id="who" value="{{ old('who') }}">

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
<div class="promise">
  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5.5c0 4.4-3 8.2-7 9.5-4-1.3-7-5.1-7-9.5V6z"/><path d="M8.8 12.2l2.2 2.2 4.2-4.4"/></svg>
  <div><b>{{ $t('promise_t') }}</b><span>{{ $t('promise_b') }}</span></div>
</div>
<script>
(function(){
  var tabs=document.querySelectorAll('.tabs button'),f=document.getElementById('f'),sv=document.getElementById('surveys'),
      kind=document.getElementById('kind'),lt=document.getElementById('lt'),ta=document.getElementById('text'),wc=document.getElementById('wc'),
      who=document.getElementById('who'),radios=document.querySelectorAll('input[name=who_pick]');
  var L={taklif:[<?= json_encode($t('your_suggest')) ?>,<?= json_encode($t('ph_suggest')) ?>],etiroz:[<?= json_encode($t('your_object')) ?>,<?= json_encode($t('ph_object')) ?>]};
  var cur='<?= $openSurvey ? 'survey' : $kind ?>';
  function pickedWho(){var c=document.querySelector('input[name=who_pick]:checked');return c?c.value:''}
  function showSurvey(){
    var w=pickedWho();
    document.getElementById('sv-pick').hidden=!!w;
    document.querySelectorAll('.sv').forEach(function(e){e.hidden=e.dataset.who!==w});
  }
  function show(k){
    cur=k;
    tabs.forEach(function(b){b.classList.toggle('on',b.dataset.tab===k)});
    if(k==='survey'){f.hidden=true;sv.hidden=false;showSurvey();return}
    sv.hidden=true;f.hidden=false;kind.value=k;lt.textContent=L[k][0];ta.placeholder=L[k][1];
  }
  tabs.forEach(function(b){b.addEventListener('click',function(){show(b.dataset.tab)})});
  radios.forEach(function(r){r.addEventListener('change',function(){who.value=r.value;if(cur==='survey')showSurvey()})});
  who.value=pickedWho()||who.value;
  function count(){var s=ta.value.trim();wc.textContent=s?s.split(/\s+/).length:0}
  ta.addEventListener('input',count);count();

  /* so'rovnoma: progress, «Boshqa» matn maydoni, yuborish tugmasi */
  document.querySelectorAll('.svf').forEach(function(form){
    var total=+form.dataset.total,bar=form.querySelector('.bar i'),pn=form.querySelector('.pn'),btn=form.querySelector('.svsend');
    function upd(){
      var done=0;
      form.querySelectorAll('.q').forEach(function(q){
        var on=q.querySelectorAll('input:checked'),ok=on.length>0;
        var o=q.querySelector('.oth'),t=q.querySelector('.otx');
        if(o){t.hidden=!o.checked;if(o.checked&&t.value.trim().length<2)ok=false}
        if(ok)done++;
      });
      bar.style.width=(total?done*100/total:0)+'%';pn.textContent=done+' / '+total;
      var contact=true;form.querySelectorAll('input[name=name],input[name=phone]').forEach(function(i){if(!i.value.trim())contact=false});
      btn.disabled=!(done===total&&contact);
    }
    form.addEventListener('input',upd);form.addEventListener('change',upd);upd();
  });
  show(cur);
})();
</script>
@endsection
