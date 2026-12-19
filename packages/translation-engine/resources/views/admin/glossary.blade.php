@extends(config('translation.admin.layout'))

@section('title', 'Translation glossary')

{{-- Errors of this form are shown under the fields, not in the box at the top. --}}
@section('inline_errors', '1')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>Glossary.</h2>
    @if(config('translation.admin.show_help', true))<p>Words that are never translated: brand, product and people's names. The translator copies them exactly as written here, and a machine translation that changes one is turned down and tried again. Translations you write by hand are not checked, so you can still choose otherwise.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')

<form class="card gl-add" method="POST" action="{{ route('translation-engine.glossary.store') }}" data-gl-form data-terms="{{ json_encode($terms->pluck('term')->map(fn ($t) => mb_strtolower($t))->values()) }}">
  @csrf
  <div class="field">
    <label for="gl-term">Word or name</label>
    <input id="gl-term" name="term" value="{{ old('term') }}" maxlength="100" required placeholder="For example Fleetman PLUS" autocomplete="off" aria-describedby="gl-term-msg" data-gl-term @if($errors->has('term')) aria-invalid="true" @endif>
    {{-- Filled by the page as you type; the server's answer is the starting text after a failed save. --}}
    <p class="gl-msg" id="gl-term-msg" role="status" aria-live="polite" data-gl-msg data-server="{{ $errors->first('term') }}" data-server-value="{{ old('term') }}" @if(! $errors->has('term')) hidden @endif>{{ $errors->first('term') }}</p>
  </div>
  <div class="field">
    <label for="gl-note">Note <span class="muted">(optional)</span></label>
    <input id="gl-note" name="note" value="{{ old('note') }}" maxlength="255" placeholder="For example our product name" autocomplete="off" @if($errors->has('note')) aria-invalid="true" aria-describedby="gl-note-msg" @endif>
    @if($errors->has('note'))<p class="gl-msg" id="gl-note-msg">{{ $errors->first('note') }}</p>@endif
  </div>
  <button class="btn primary" type="submit" data-gl-submit @if($errors->has('term')) disabled @endif>Add to glossary</button>
  @if(config('translation.admin.show_help', true))<p class="help gl-help">Write it exactly as it should appear, with the same capitals. It is found in the English whatever the capitals, but only as a whole word (“ERP” does not match “ERPNext”).</p>@endif
</form>

@if($terms->count())
  <p class="tr-meta">{{ $terms->count() }} {{ \Illuminate\Support\Str::plural('word', $terms->count()) }}</p>
  <ul class="tr-rows" role="list">
    @foreach($terms as $term)
      @php
        $changed = $broken[$term->term] ?? collect();
      @endphp
      <li class="tr-row gl-row">
        <div>
          <p class="tr-kicker">Kept as written</p>
          <p class="gl-term" translate="no">{{ $term->term }}</p>
          @if($term->note)<p class="tr-meta">{{ $term->note }}</p>@endif
        </div>
        <div>
          <p class="tr-kicker">Published translations</p>
          @if($changed->isEmpty())
            <span class="tr-state tr-state-current">All keep it</span>
          @else
            <span class="tr-state tr-state-outdated">{{ $changed->count() }} {{ $changed->count() === 1 ? 'translation changes' : 'translations change' }} it</span>
            <ul class="gl-examples" role="list">
              @foreach($changed->take(3) as $translation)
                <li>
                  <a href="{{ route('translation-engine.show', $translation->source) }}">{{ $languages[$translation->locale]->name ?? $translation->locale }}: {{ \Illuminate\Support\Str::limit(strip_tags($translation->value), 70) }}</a>
                </li>
              @endforeach
              @if($changed->count() > 3)<li class="muted">and {{ $changed->count() - 3 }} more</li>@endif
            </ul>
          @endif
        </div>
        <div class="tr-row-side gl-actions">
          @if($changed->isNotEmpty())
            <form method="POST" action="{{ route('translation-engine.glossary.retranslate', $term) }}" onsubmit="return confirm(@js('Send ' . $changed->count() . ' ' . ($changed->count() === 1 ? 'text' : 'texts') . ' to the translator again? It costs a little; the new versions wait in Review for your approval.'))">
              @csrf
              <button class="btn small primary" type="submit">Translate again</button>
            </form>
          @endif
          <form method="POST" action="{{ route('translation-engine.glossary.destroy', $term) }}" onsubmit="return confirm(@js('Remove “' . $term->term . '” from the glossary? New translations may then translate it.'))">
            @csrf
            @method('DELETE')
            <button class="btn small danger" type="submit" aria-label="Remove {{ $term->term }}">Remove</button>
          </form>
        </div>
      </li>
    @endforeach
  </ul>
@else
  <div class="empty-list-card">The glossary is empty. Add names that must stay as they are.</div>
@endif
<script>
(function () {
  var form = document.querySelector('[data-gl-form]');
  if (!form) return;
  var input = form.querySelector('[data-gl-term]');
  var msg = form.querySelector('[data-gl-msg]');
  var button = form.querySelector('[data-gl-submit]');
  var terms = [];
  try { terms = JSON.parse(form.getAttribute('data-terms') || '[]'); } catch (e) {}
  var serverText = msg.getAttribute('data-server') || '';
  var serverValue = (msg.getAttribute('data-server-value') || '').trim();

  // The same rule the server applies: a word is taken whatever its capitals.
  function problem() {
    var value = input.value.trim();
    if (value !== '' && terms.indexOf(value.toLowerCase()) !== -1) return '“' + value + '” is already in the glossary.';
    if (serverText !== '' && value === serverValue) return serverText;
    return '';
  }

  function check() {
    var text = problem();
    msg.textContent = text;
    msg.hidden = text === '';
    button.disabled = text !== '';
    if (text !== '') input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
  }

  input.addEventListener('input', check);
  form.addEventListener('submit', function (event) { if (problem() !== '') { event.preventDefault(); input.focus(); } });
  check();
})();
</script>
@endsection
