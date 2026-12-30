{{-- A list of uploaded files. Needs: $employee, $files; optional $remove = ['list' => ..., 'index' => ...] to allow removing. --}}
@if (empty($files))
    <span class="text-slate-400">No files</span>
@elseif (! \App\Support\Access::seesFields(auth()->user(), $employee, 'documents'))
    <span class="text-slate-500">Restricted</span>
@else
    <ul class="space-y-1">
        @foreach ($files as $f => $file)
            <li class="flex items-center gap-1.5">
                <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5"/></svg>
                <a href="{{ route('employees.file', ['employee' => $employee, 'path' => $file['path']]) }}" target="_blank" class="max-w-[14rem] truncate text-[var(--brand)] hover:underline" title="{{ $file['name'] }}">{{ $file['name'] }}</a>
                @if (! empty($file['kind']))<span class="badge bg-slate-100 text-slate-600">{{ $file['kind'] }}</span>@endif
                @isset($remove)
                    <button type="button" wire:click="removeFile('{{ $remove['list'] }}', '{{ $remove['index'] }}', {{ $f }})" class="text-slate-400 hover:text-red-600" title="Remove {{ $file['name'] }}" aria-label="Remove {{ $file['name'] }}">✕</button>
                @endisset
            </li>
        @endforeach
    </ul>
@endif
