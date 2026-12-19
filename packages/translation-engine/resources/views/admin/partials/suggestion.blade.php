{{--
  Review card (spec 3.5). Needs: $suggestion, $published (?Translation), $language.
  The live text stays on the site until a button here is pressed.
--}}
@php
  $englishBefore = $published?->source_text;
  $englishChanged = $englishBefore !== null && $englishBefore !== $suggestion->source_text;
  $formId = 'tr-decide-' . $suggestion->id;
@endphp
<article class="tr-review" aria-labelledby="{{ $formId }}-title">
  <header class="tr-review-head">
    <div>
      @php $place = $suggestion->source ? \Itqan\TranslationEngine\Http\Controllers\TranslationController::placeOf($suggestion->source) : null; @endphp
      @if($place)
        {{-- Which part of the site this text is in, so it can be found and fixed there. --}}
        <p class="tr-place">
          <span class="tr-place-section">Section: <strong>{{ $place['section'] }}</strong></span>
          <span class="tr-place-field">Field: <strong>{{ $place['field'] }}</strong></span>
          @if($place['url'])<a href="{{ $place['url'] . (str_contains($place['url'], '?') ? '&' : '?') . http_build_query(['from' => request()->fullUrl()]) }}">Edit the English in {{ $place['section'] }} →</a>@endif
        </p>
      @else
        <p class="tr-kicker">Field</p>
      @endif
      {{-- Only say the English changed when it really did; a "Translate again" gives a new suggestion for the same English. --}}
      <h3 id="{{ $formId }}-title">{{ $englishChanged ? 'English content changed. ' : 'A new ' . $language->name . ' translation is ready. ' }}Replace the {{ $language->name }} translation?</h3>
      <p class="muted">A new translation was {{ in_array($suggestion->origin, ['memory', 'history'], true) ? 'recovered from saved memory' : 'generated' }}. The existing one stays live until you decide.</p>
    </div>
    @if(! empty($showOpen))
      <a class="btn small" href="{{ route('translation-engine.show', ['source' => $suggestion->source_id, 'locale' => $suggestion->locale, 'back' => request()->fullUrl()]) }}">Open field</a>
    @endif
  </header>

  @if($englishChanged)
    <div class="tr-compare tr-compare-english">
      <div>
        <p class="tr-col-label">English before</p>
        <div class="tr-text tr-text-old">{!! nl2br(e($englishBefore)) !!}</div>
      </div>
      <div>
        <p class="tr-col-label">English now · version {{ $suggestion->source_version }}</p>
        <div class="tr-text">{!! nl2br(e($suggestion->source_text)) !!}</div>
      </div>
    </div>
  @else
    <div class="tr-english-once">
      <p class="tr-col-label">English · version {{ $suggestion->source_version }}</p>
      <div class="tr-text">{!! nl2br(e($suggestion->source_text)) !!}</div>
    </div>
  @endif

  <div class="tr-compare">
    <div class="tr-side">
      <p class="tr-col-label">Existing translation</p>
      <p class="tr-meta">Currently published · revision {{ $suggestion->base_revision ?? '—' }}</p>
      <div class="tr-text" lang="{{ $suggestion->locale }}">{!! nl2br(e($published?->value ?? '')) !!}</div>
    </div>
    <div class="tr-side tr-side-new">
      <p class="tr-col-label">Suggested translation</p>
      <p class="tr-meta">New English version {{ $suggestion->source_version }} · {{ \Itqan\TranslationEngine\Http\Controllers\TranslationController::originLabel($suggestion->origin) }}</p>
      <div class="tr-text" lang="{{ $suggestion->locale }}">{!! nl2br(e($suggestion->value)) !!}</div>
    </div>
  </div>

  <div class="tr-actions">
    <form method="POST" action="{{ route('translation-engine.decide', $suggestion) }}">
      @csrf
      <input type="hidden" name="decision" value="keep">
      <button class="btn small" type="submit">Keep existing</button>
    </form>
    <form method="POST" action="{{ route('translation-engine.decide', $suggestion) }}">
      @csrf
      <input type="hidden" name="decision" value="accept">
      <button class="btn small primary" type="submit">Accept &amp; replace</button>
    </form>
    <details class="tr-edit" @if(old('decision') === 'edit' && (int) old('suggestion_id') === $suggestion->id) open @endif>
      <summary class="btn small">Edit &amp; replace</summary>
      <form method="POST" action="{{ route('translation-engine.decide', $suggestion) }}" class="field">
        @csrf
        <input type="hidden" name="decision" value="edit">
        <input type="hidden" name="suggestion_id" value="{{ $suggestion->id }}">
        <label for="{{ $formId }}-value">Your {{ $language->name }} text</label>
        <textarea id="{{ $formId }}-value" name="value" lang="{{ $suggestion->locale }}" rows="{{ min(12, max(3, substr_count($suggestion->value, "\n") + 3)) }}" required>{{ (int) old('suggestion_id') === $suggestion->id ? old('value') : $suggestion->value }}</textarea>
        @if(in_array($suggestion->source->content_format ?? 'text', ['lines', 'pairs'], true))
          <span class="help">Keep one line for each English line{{ ($suggestion->source->content_format ?? '') === 'pairs' ? ', with " | " between heading and text' : '' }}.</span>
        @endif
        <div class="button-row"><button class="btn small primary" type="submit">Save &amp; replace</button></div>
      </form>
    </details>
  </div>
</article>
