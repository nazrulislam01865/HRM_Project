@props(['title', 'subtitle' => null, 'close', 'open' => true, 'always' => false])
{{-- A side panel that sits beside the page on wide screens (like a form column) and slides over the page on small ones.
     With "always" it is shown beside the page even while closed (the form is then always ready). --}}
@if ($open || $always)
    <aside @class(['fixed inset-0 z-50 flex justify-end xl:static xl:z-auto xl:block xl:self-start xl:sticky xl:top-4' => $open, 'hidden xl:sticky xl:top-4 xl:block xl:self-start' => ! $open])
           x-data="{ narrow: window.matchMedia('(max-width: 1279px)').matches }" x-init="window.matchMedia('(max-width: 1279px)').addEventListener('change', e => narrow = e.matches)"
           x-trap.noscroll.inert="narrow && {{ $open ? 'true' : 'false' }}" @keydown.escape.window="narrow && {{ $open ? 'true' : 'false' }} && $wire.{{ $close }}()"
           role="complementary" aria-labelledby="dock-title">
        <button type="button" class="absolute inset-0 h-full w-full cursor-default bg-slate-900/40 xl:hidden" wire:click="{{ $close }}" aria-label="Close panel" tabindex="-1"></button>
        <div class="relative flex h-full w-full flex-col bg-white shadow-2xl sm:max-w-lg xl:h-auto xl:max-w-none xl:rounded-xl xl:border xl:border-slate-200 xl:shadow-sm">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div class="min-w-0">
                    <h2 id="dock-title" class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
                    @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>@endif
                </div>
                <button type="button" wire:click="{{ $close }}" @class(['flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-[var(--brand)]', 'xl:hidden' => $always]) aria-label="Close">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto px-5 py-5 xl:overflow-visible">{{ $slot }}</div>
            @isset($footer)
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 px-5 py-3">{{ $footer }}</div>
            @endisset
        </div>
    </aside>
@endif
