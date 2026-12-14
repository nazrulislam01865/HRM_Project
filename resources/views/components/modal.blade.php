@props(['title', 'subtitle' => null, 'close', 'size' => 'max-w-xl'])

<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:items-center"
     x-data x-on:keydown.escape.window="$wire.{{ $close }}()" wire:click.self="{{ $close }}">
    <div class="w-full {{ $size }} rounded-2xl bg-white shadow-xl" role="dialog" aria-modal="true">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
            <div>
                <h2 class="text-lg font-semibold">{{ $title }}</h2>
                @if ($subtitle)<p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>@endif
            </div>
            <button type="button" wire:click="{{ $close }}" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" aria-label="Close">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        {{ $slot }}
    </div>
</div>
