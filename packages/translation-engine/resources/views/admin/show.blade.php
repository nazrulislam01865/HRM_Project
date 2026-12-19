@extends(config('translation.admin.layout'))

@section('title', 'Translation')

@section('content')
@php
  $language = $languages->firstWhere('code', $locale);
  $state = \Itqan\TranslationEngine\Http\Controllers\TranslationController::state($source, $translation, $suggestion, $lastRequest);
  $isList = in_array($source->content_format, ['lines', 'pairs'], true);
@endphp

<p class="tr-back">
  <a href="{{ $back }}">← All translations</a>
  @if($editPage = \Itqan\TranslationEngine\Http\Controllers\TranslationController::editPageFor($source->group_key))
    <a href="{{ $editPage['url'] . (str_contains($editPage['url'], '?') ? '&' : '?') . http_build_query(['from' => request()->fullUrl()]) }}">Edit the English in {{ $editPage['label'] }} →</a>
  @endif
</p>

<header class="tr-field-head">
  <p class="tr-kicker">{{ $source->label }}</p>
  <div class="button-row">
    @include('translation-engine::admin.partials.state', ['state' => $state])
    @unless($source->active)<span class="tr-state tr-state-missing">Not translated (empty or hidden)</span>@endunless
  </div>
</header>

@include('translation-engine::admin.partials.nav')
@include('translation-engine::admin.partials.languages', ['languages' => $languages, 'locale' => $locale, 'counts' => $pendingCounts])

<section class="card tr-english" aria-labelledby="tr-english-title">
  <h3 id="tr-english-title">English (original)</h3>
  <div class="tr-text">{!! nl2br(e($source->source_text)) !!}</div>
  <p class="help">Version {{ $source->source_version }} · changed {{ $source->updated_at?->diffForHumans() }} · edit the English in its own admin page.</p>
</section>

@if($suggestion)
  @include('translation-engine::admin.partials.suggestion', ['suggestion' => $suggestion, 'published' => $translation, 'language' => $language])
@endif

<section class="card tr-editor" aria-labelledby="tr-editor-title">
  <h3 id="tr-editor-title">Published {{ $language?->name }} translation</h3>
  @if($translation)
    <p class="tr-meta">
      Revision {{ $translation->revision }} · {{ \Itqan\TranslationEngine\Http\Controllers\TranslationController::originLabel($translation->origin) }}
      · {{ $translation->published_at?->format('d M Y, H:i') }}@if($translation->editor) · by {{ $translation->editor->name }}@endif
    </p>
    @unless($translation->isCurrentFor($source))
      <div class="admin-note">This was written for older English: “{{ \Illuminate\Support\Str::limit(strip_tags((string) $translation->source_text), 160) }}”. It stays live until it is updated.</div>
    @endunless
  @else
    <p class="tr-meta">No translation yet. Whatever you save here is published straight away for {{ $language?->name }}.</p>
  @endif

  <form method="POST" action="{{ route('translation-engine.update', [$source, $locale]) }}" class="field">
    @csrf
    @method('PUT')
    <input type="hidden" name="revision" value="{{ $translation?->revision }}">
    <label for="tr-value">{{ $language?->name }} text</label>
    <textarea id="tr-value" name="value" lang="{{ $locale }}" rows="{{ min(14, max(4, substr_count((string) ($translation?->value ?? $source->source_text), "\n") + 3)) }}" required>{{ old('value', $translation?->value) }}</textarea>
    <span class="help">
      @if($source->content_format === 'html')Keep formatting marks such as &lt;br&gt; and &lt;em&gt; exactly as in the English. @endif
      @if($isList)Keep one line for each English line{{ $source->content_format === 'pairs' ? ', with " | " between heading and text' : '' }}. @endif
      Saving publishes it and keeps the old one in the history.
    </span>
    <div class="button-row"><button class="btn primary" type="submit">Save &amp; publish</button></div>
  </form>
</section>

<section class="card tr-work" aria-labelledby="tr-work-title">
  <h3 id="tr-work-title">Translator</h3>
  @if($lastRequest)
    <p class="tr-meta">
      Last work: {{ ucfirst($lastRequest->status) }}@if($lastRequest->result) ({{ $lastRequest->result }}@if($lastRequest->result_origin), {{ \Itqan\TranslationEngine\Http\Controllers\TranslationController::originLabel($lastRequest->result_origin) }}@endif)@endif
      · {{ $lastRequest->updated_at?->diffForHumans() }} · {{ $lastRequest->attempts }} {{ \Illuminate\Support\Str::plural('try', $lastRequest->attempts) }}
    </p>
    @if($lastRequest->error)<div class="error-list">{{ $lastRequest->error }}</div>@endif
  @else
    <p class="tr-meta">No translation work yet for this field.</p>
  @endif
  <div class="button-row">
    @if($lastRequest && $lastRequest->status === 'failed')
      <form method="POST" action="{{ route('translation-engine.retry', $lastRequest) }}">
        @csrf
        <button class="btn small" type="submit" @disabled(! $canGenerate)>Try again</button>
      </form>
    @endif
    <form method="POST" action="{{ route('translation-engine.regenerate', [$source, $locale]) }}" onsubmit="return confirm('Ask the translator for a fresh {{ $language?->name }} translation? It skips saved memory and may cost a little. It arrives as a suggestion; nothing changes until you accept it.')">
      @csrf
      <button class="btn small" type="submit" @disabled(! $canGenerate || ! $source->active)>Request a fresh translation</button>
    </form>
  </div>
  @unless($canGenerate)<p class="help">Making translations is switched off, so these buttons are disabled.</p>@endunless
</section>

<section class="card tr-history" aria-labelledby="tr-history-title">
  <h3 id="tr-history-title">History</h3>
  @forelse($revisions as $revision)
    <div class="tr-revision {{ $revision->archived_at ? '' : 'is-live' }}">
      <div class="tr-revision-head">
        <strong>Revision {{ $revision->revision }}</strong>
        @if(! $revision->archived_at)<span class="tr-state tr-state-current">Live</span>@endif
        <span class="tr-meta">{{ \Itqan\TranslationEngine\Http\Controllers\TranslationController::originLabel($revision->origin) }} · {{ $revision->created_at?->format('d M Y, H:i') }}@if($revision->author) · {{ $revision->author->name }}@endif</span>
      </div>
      <div class="tr-text" lang="{{ $locale }}">{!! nl2br(e($revision->value)) !!}</div>
      @if($revision->archived_at)
        <form method="POST" action="{{ route('translation-engine.restore', $revision) }}" onsubmit="return confirm('Put revision {{ $revision->revision }} back on the site? The current text stays in the history.')">
          @csrf
          <button class="btn small" type="submit">Restore this version</button>
        </form>
      @endif
    </div>
  @empty
    <p class="tr-meta">No versions yet.</p>
  @endforelse
</section>
@endsection
