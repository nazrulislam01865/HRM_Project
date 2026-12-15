@props(['text', 'label'])
{{-- Small copy icon. Shows a tick for a moment after copying. --}}
<button type="button" x-data="{ done: false }"
        x-on:click="copyText(@js((string) $text)).then(ok => { done = ok; setTimeout(() => done = false, 1500) })"
        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-800"
        title="Copy {{ $label }}" aria-label="Copy {{ $label }} {{ $text }}">
    <svg x-show="!done" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/><rect x="8" y="8" width="12" height="12" rx="2"/></svg>
    <svg x-show="done" x-cloak class="h-4 w-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
    <span x-show="done" x-cloak class="sr-only" role="status">Copied</span>
</button>
