@extends(config('translation.admin.layout'))

@section('title', 'Review translations')

@section('content')
@include('translation-engine::admin.partials.back')
<div class="page-head">
  <div>
    <h2>Review.</h2>
    @if(config('translation.admin.show_help', true))<p>New translations waiting for your choice. Each card shows the section it belongs to. The live translation stays until you choose. Deciding for one language does not change the other.</p>@endif
  </div>
</div>

@include('translation-engine::admin.partials.nav')
@include('translation-engine::admin.partials.languages', ['languages' => $languages, 'locale' => $locale, 'counts' => $pendingCounts])

@php $language = $languages->firstWhere('code', $locale); @endphp

@forelse($suggestions as $suggestion)
  @include('translation-engine::admin.partials.suggestion', [
    'suggestion' => $suggestion,
    'published' => $published->get($suggestion->source_id),
    'language' => $language,
    'showOpen' => true,
  ])
@empty
  <div class="empty-list-card">Nothing is waiting for review in {{ $language?->name }}.</div>
@endforelse

@if($suggestions->hasPages())
  {{ $suggestions->links('translation-engine::admin.partials.pagination') }}
@endif
@endsection
