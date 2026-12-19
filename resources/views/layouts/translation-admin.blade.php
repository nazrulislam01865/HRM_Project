{{-- The translation engine's admin screens (packages/translation-engine) inside the HRMS layout.
     The engine's views yield 'title' and 'content'; styles and scripts they push are printed here. --}}
@component('layouts.app')
    <x-page-header :title="View::yieldContent('title', 'Translations')" subtitle="Chinese wording of the HRMS screens, made by the AI translator and checked here." :crumbs="['Reporting & Admin', 'Translations']" />
    @stack('styles')
    {{-- The engine swaps tab, language and filter clicks into ".content" in place (no reload), so the wrapper must have that class. --}}
    <div class="translation-admin content overflow-x-auto">
        @yield('content')
    </div>
    @stack('scripts')
@endcomponent
