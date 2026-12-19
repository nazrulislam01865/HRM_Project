{{-- Bangla | Chinese switch. Each language is reviewed on its own. --}}
@php $counts = $counts ?? []; @endphp
<div class="tr-langs" role="tablist" aria-label="Language">
  @foreach($languages as $language)
    <a role="tab" aria-selected="{{ $language->code === $locale ? 'true' : 'false' }}"
       class="{{ $language->code === $locale ? 'active' : '' }}"
       href="{{ request()->fullUrlWithQuery(['locale' => $language->code, 'page' => null]) }}">
      <span class="tr-lang-name">
        <span>{{ $language->name }}</span>
        <small lang="{{ $language->code }}">{{ $language->native_name }}</small>
      </span>
      @if(($counts[$language->code] ?? 0) > 0)<span class="nav-count" aria-label="{{ $counts[$language->code] }} waiting for review">{{ $counts[$language->code] }}</span>@endif
    </a>
  @endforeach
</div>
@include('translation-engine::admin.partials.swap')
