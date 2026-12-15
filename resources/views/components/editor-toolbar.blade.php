{{-- Formatting buttons for the templateEditor Alpine component (resources/js/app.js). --}}
<div class="flex flex-wrap items-center gap-0.5 border-b border-slate-200 bg-slate-50 px-2 py-1.5" role="toolbar" aria-label="Formatting">
    @php
        $tools = [
            ['bold', 'Bold', '<path d="M7 5h6a3.5 3.5 0 010 7H7zM7 12h7a3.5 3.5 0 010 7H7z"/>'],
            ['italic', 'Italic', '<path d="M14 5h-4M14 19h-4M14 5l-4 14"/>'],
            ['underline', 'Underline', '<path d="M7 4v7a5 5 0 0010 0V4M5 20h14"/>'],
            null,
            ['justifyLeft', 'Align left', '<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>'],
            ['justifyCenter', 'Align center', '<path d="M4 6h16M7 10h10M4 14h16M7 18h10"/>'],
            ['justifyRight', 'Align right', '<path d="M4 6h16M10 10h10M4 14h16M10 18h10"/>'],
            null,
            ['insertUnorderedList', 'Bulleted list', '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>'],
            ['insertOrderedList', 'Numbered list', '<path d="M10 6h10M10 12h10M10 18h10M4 5h1v4M4 17h2l-2 2h2"/>'],
            null,
            ['code', 'Code', '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4"/>'],
            ['table', 'Insert table', '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 10h18M3 15h18M9 5v14M15 5v14"/>'],
        ];
    @endphp
    @foreach ($tools as $tool)
        @if ($tool === null)
            <span class="mx-1 h-5 w-px bg-slate-300" aria-hidden="true"></span>
        @else
            <button type="button" x-on:mousedown.prevent x-on:click="cmd(@js($tool[0]))" class="rounded p-1.5 text-slate-600 hover:bg-white hover:text-slate-900" title="{{ $tool[1] }}" aria-label="{{ $tool[1] }}">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $tool[2] !!}</svg>
            </button>
        @endif
    @endforeach
</div>
