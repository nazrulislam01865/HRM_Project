@props([
    'wireModel',
    'currentUrl' => null,
    'initials' => null,
    'label' => 'Photo',
    'hint' => 'JPG or PNG, up to 2 MB. It is cropped to a square automatically.',
    'size' => 'h-24 w-24',
    'autoSaveMethod' => null,
    'removeMethod' => null,
    'maxSizeMb' => 2,
])
{{-- Modern avatar/logo upload: click or drag a photo, position and zoom it in a crop dialog, then it uploads. --}}
<div x-data="photoUpload({ wireModel: @js($wireModel), autoSaveMethod: @js($autoSaveMethod), removeMethod: @js($removeMethod), maxSizeMb: {{ $maxSizeMb }} })"
     x-on:dragover.prevent="dragOver = true" x-on:dragleave.prevent="dragOver = false" x-on:drop.prevent="onDrop($event)">
    <div class="flex flex-wrap items-center gap-4">
        <button type="button" x-on:click="pick()"
                class="group relative {{ $size }} shrink-0 overflow-hidden rounded-full ring-2 ring-offset-2 transition"
                :class="dragOver ? 'ring-[var(--brand)]' : 'ring-slate-200'"
                aria-label="Change {{ strtolower($label) }}">
            @if ($currentUrl)
                <img src="{{ $currentUrl }}" alt="" class="h-full w-full object-cover">
            @elseif ($initials)
                <span class="flex h-full w-full items-center justify-center bg-blue-50 text-2xl font-bold text-blue-700">{{ $initials }}</span>
            @else
                <span class="flex h-full w-full items-center justify-center bg-slate-100 text-slate-400">
                    <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M4 8h16M4 8a2 2 0 00-2 2v8a2 2 0 002 2h16a2 2 0 002-2v-8a2 2 0 00-2-2M4 8l2.5-4h11L20 8"/></svg>
                </span>
            @endif
            <span class="absolute inset-0 flex items-center justify-center bg-black/0 text-white opacity-0 transition group-hover:bg-black/40 group-hover:opacity-100">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M4 8h16M4 8a2 2 0 00-2 2v8a2 2 0 002 2h16a2 2 0 002-2v-8a2 2 0 00-2-2M4 8l2.5-4h11L20 8"/></svg>
            </span>
        </button>
        <div class="min-w-0 flex-1">
            <input x-ref="input" type="file" accept="image/png,image/jpeg" class="sr-only" x-on:change="onInputChange($event)">
            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="pick()" class="btn">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M4 8h16M4 8a2 2 0 00-2 2v8a2 2 0 002 2h16a2 2 0 002-2v-8a2 2 0 00-2-2M4 8l2.5-4h11L20 8"/></svg>
                    {{ $currentUrl ? 'Change '.strtolower($label) : 'Upload '.strtolower($label) }}
                </button>
                @if ($removeMethod && $currentUrl)
                    <button type="button" x-on:click="remove()" class="btn text-red-600">Remove</button>
                @endif
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ $hint }} Drag a file onto the photo, too.</p>
            <p x-show="error" x-cloak x-text="error" class="error"></p>
        </div>
    </div>

    {{-- Crop dialog --}}
    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4" x-on:keydown.escape.window="closeCrop()">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl">
                <h2 class="mb-1 text-base font-semibold">Position your {{ strtolower($label) }}</h2>
                <p class="mb-3 text-sm text-slate-500">Drag to reposition, use the slider to zoom.</p>
                <div x-ref="stage"
                     class="relative mx-auto h-[280px] w-[280px] touch-none select-none overflow-hidden rounded-full bg-slate-100 ring-1 ring-slate-200"
                     x-on:mousedown="onStageDown($event)" x-on:mousemove.window="onStageMove($event)" x-on:mouseup.window="onStageUp()"
                     x-on:touchstart="onStageDown($event)" x-on:touchmove="onStageMove($event)" x-on:touchend="onStageUp()"
                     x-on:wheel="onWheel($event)">
                    <img x-ref="stageImg" draggable="false" class="absolute left-0 top-0 max-w-none cursor-move" alt="Crop preview">
                </div>
                <div class="mt-4 flex items-center gap-3">
                    <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/></svg>
                    <input type="range" min="1" max="3" step="0.01" class="w-full" x-model.number="zoomModel" x-on:input="onZoomInput()">
                    <svg class="h-5 w-5 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/></svg>
                </div>
                <div x-show="uploading" x-cloak class="mt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-[var(--brand)] transition-all" :style="`width:${progress}%`"></div></div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" x-on:click="closeCrop()" class="btn" :disabled="uploading">Cancel</button>
                    <button type="button" x-on:click="confirm()" class="btn-primary" :disabled="uploading">
                        <span x-show="!uploading">Use this photo</span>
                        <span x-show="uploading" x-cloak>Uploading… <span x-text="progress + '%'"></span></span>
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>
