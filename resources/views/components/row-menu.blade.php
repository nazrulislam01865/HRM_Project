@props(['label' => 'More actions'])
{{-- The "more actions" chevron next to a row's main action. The menu floats above the table so a scrolling table never clips it. --}}
<div class="relative inline-block" x-data="{ o: false, top: 0, left: 0 }" @keydown.escape="o = false" @click.outside="o = false" @scroll.window="o = false">
    <button type="button" x-ref="btn" @click="const r = $refs.btn.getBoundingClientRect(); top = r.bottom + 4; left = Math.max(8, r.right - 192); o = ! o" aria-haspopup="menu" :aria-expanded="o"
            class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-[var(--brand)]" aria-label="{{ $label }}">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
    </button>
    <div x-show="o" x-cloak role="menu" :style="`top:${top}px;left:${left}px`" @click="o = false" class="fixed z-50 w-48 rounded-lg border border-slate-200 bg-white py-1 text-left text-sm shadow-lg">{{ $slot }}</div>
</div>
