@props(['wireModel', 'accept' => '', 'hint' => '', 'name' => 'file', 'selected' => null])
@php $selectedName = is_object($selected) && method_exists($selected, 'getClientOriginalName') ? $selected->getClientOriginalName() : (is_string($selected) ? $selected : null); @endphp
{{-- Modern drag-and-drop file picker. It wraps a normal wire:model file input so the
     server side (validation, storage) is unchanged; only the look is different. --}}
<div x-data="fileDropzone()" data-selected="{{ $selectedName }}" x-on:dragover.prevent="dragOver = true" x-on:dragleave.prevent="dragOver = false" x-on:drop.prevent="onDrop($event)">
    <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed px-4 py-6 text-center transition"
           :class="dragOver ? 'border-[var(--brand)] bg-blue-50' : 'border-slate-300 bg-slate-50 hover:bg-slate-100'">
        <svg class="h-7 w-7 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5l5 5"/><path d="M4 16v3a2 2 0 002 2h12a2 2 0 002-2v-3"/></svg>
        <span class="text-sm font-medium text-slate-700" x-show="!fileName">Click to choose a file, or drag it here</span>
        <span class="max-w-full truncate text-sm font-medium text-[var(--brand)]" x-show="fileName" x-text="fileName"></span>
        @if ($hint)<span class="text-xs text-slate-500">{{ $hint }}</span>@endif
        <input x-ref="input" type="file" wire:model="{{ $wireModel }}" @if ($accept) accept="{{ $accept }}" @endif x-on:change="onChange($event)" class="sr-only">
    </label>
    <div class="mt-1 flex items-center justify-between">
        <div wire:loading wire:target="{{ $wireModel }}" class="text-xs text-slate-500">Uploading…</div>
        <button type="button" x-show="fileName" x-cloak x-on:click="clear()" class="text-xs text-slate-500 hover:text-red-600">Remove file</button>
    </div>
    @error($wireModel) <p class="error">{{ $message }}</p> @enderror
</div>
