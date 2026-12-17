<form method="post" action="{{ $action }}" style="margin-top:8px">@csrf
  <label>Turi:
    <select name="type" style="padding:6px;border:1px solid var(--line);border-radius:8px">
      <option value="multi" {{ ($q?->type ?? 'multi') === 'multi' ? 'selected' : '' }}>Bir nechta javob</option>
      <option value="single" {{ ($q?->type) === 'single' ? 'selected' : '' }}>Bitta javob</option>
    </select>
  </label>
  <label style="margin-left:12px"><input type="checkbox" name="other" value="1" {{ ($q?->other ?? true) ? 'checked' : '' }}> «Boshqa» (erkin matn) varianti</label>
  @foreach ($langs as $l)
    <div class="muted" style="margin-top:8px">Savol — {{ $ln[$l] }}</div>
    <input type="text" name="text[{{ $l }}]" value="{{ $q?->text[$l] ?? '' }}" maxlength="500" @if ($l === 'uz') required @endif>
  @endforeach
  @foreach ($langs as $l)
    <div class="muted" style="margin-top:8px">Variantlar — {{ $ln[$l] }} (har qator — bitta variant{{ $l === 'uz' ? '' : '; o‘zbekcha qatorlar tartibida' }})</div>
    <textarea name="options[{{ $l }}]" style="min-height:90px" @if ($l === 'uz') required @endif>{{ $q ? implode("\n", array_map(fn ($o) => $o[$l] ?? '', $q->options)) : '' }}</textarea>
  @endforeach
  @if ($q)<div class="muted" style="margin-top:8px">Tartib raqami: <input type="number" name="position" value="{{ $q->position }}" style="width:80px"></div>@endif
  <div class="row"><button class="btn">{{ $btn }}</button></div>
</form>
