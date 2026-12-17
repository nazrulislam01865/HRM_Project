@props(['title', 'subtitle' => null, 'close', 'size' => 'max-w-xl', 'scroll' => false, 'footer' => null])

{{-- scroll: a tall window. It fills the phone screen, and on larger screens fits the viewport; the title and
     the footer slot (actions) stay in view while the body scrolls. --}}
<div @class(['fixed inset-0 z-50 flex justify-center bg-slate-900/50',
             'items-start overflow-y-auto p-4 sm:items-center' => ! $scroll,
             'items-stretch sm:items-center sm:p-4' => $scroll])
     x-data x-on:keydown.escape.window="$wire.{{ $close }}()" wire:click.self="{{ $close }}">
    <div @class(['w-full bg-white shadow-xl', $size,
                 'rounded-2xl' => ! $scroll,
                 'flex h-[100dvh] flex-col sm:h-auto sm:max-h-[calc(100dvh-2rem)] sm:rounded-2xl' => $scroll])
         role="dialog" aria-modal="true">
        <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 px-4 py-3 sm:px-6 sm:py-4">
            <div class="min-w-0">
                <h2 class="text-base font-semibold sm:text-lg">{{ $title }}</h2>
                @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" wire:click="{{ $close }}" class="shrink-0 rounded-lg p-1 text-slate-500 hover:bg-slate-100" aria-label="Close">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        @if ($scroll)
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">{{ $slot }}</div>
            @if ($footer)<div class="shrink-0 border-t border-slate-200 bg-white">{{ $footer }}</div>@endif
        @else
            {{ $slot }}
            {{ $footer }}
        @endif
    </div>
</div>
