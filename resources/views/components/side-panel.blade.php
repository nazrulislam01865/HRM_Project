@props(['title', 'subtitle' => null, 'close', 'wide' => false])
{{-- A slide-over panel: full screen on phones, a right-hand drawer on larger screens. Focus stays inside; Escape closes. --}}
<div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="panel-title"
     x-data x-trap.noscroll.inert="true" @keydown.escape.window="$wire.{{ $close }}()">
    <button type="button" class="absolute inset-0 h-full w-full cursor-default bg-slate-900/40" wire:click="{{ $close }}" aria-label="Close panel" tabindex="-1"></button>
    <div @class(['relative flex h-full w-full flex-col bg-white shadow-2xl', 'sm:max-w-2xl' => $wide, 'sm:max-w-lg' => ! $wide])>
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-3.5">
            <div class="min-w-0">
                <h2 id="panel-title" class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
                @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" wire:click="{{ $close }}" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-[var(--brand)]" aria-label="Close">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto px-5 py-4">{{ $slot }}</div>
        @isset($footer)
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">{{ $footer }}</div>
        @endisset
    </div>
</div>
