@props(['label' => 'More actions'])
{{-- "⋯" dropdown. Items in the slot: <button|a role="menuitem" tabindex="-1" class="menu-item">. Arrow keys move between them. --}}
<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.btn.focus()">
    <button type="button" x-ref="btn" x-on:click="open = !open"
            x-on:keydown.down.prevent="open = true; $nextTick(() => $refs.menu.querySelector('[role=menuitem]')?.focus())"
            x-on:keydown.up.prevent="open = true; $nextTick(() => { let i = $refs.menu.querySelectorAll('[role=menuitem]'); i[i.length - 1]?.focus() })"
            class="btn px-2 py-1" aria-haspopup="menu" :aria-expanded="open" aria-label="{{ $label }}">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
    </button>
    <div x-show="open" x-cloak x-transition x-ref="menu" role="menu" x-on:click="open = false"
         x-on:keydown.down.prevent="($event.target.closest('[role=menuitem]') ?? $event.target).nextElementSibling?.focus()"
         x-on:keydown.up.prevent="($event.target.closest('[role=menuitem]') ?? $event.target).previousElementSibling?.focus()"
         class="absolute right-0 z-20 mt-1 w-48 rounded-lg border border-slate-200 bg-white py-1 text-left text-sm shadow-lg">
        {{ $slot }}
    </div>
</div>
