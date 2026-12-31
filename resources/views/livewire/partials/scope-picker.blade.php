{{-- The entries of a picked scope. $scope, $model (the wire:model path), $lists. --}}
@foreach (['departments' => ['Departments', ['departments', 'custom']], 'offices' => ['Branches', ['branches', 'custom']], 'employees' => ['Employees', ['custom']]] as $kind => [$label, $for])
    @if (in_array($scope, $for, true))
        <fieldset class="mt-2">
            <legend class="text-xs font-semibold text-slate-600">{{ $label }}</legend>
            <div class="mt-1 max-h-36 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2">
                @forelse ($lists[$kind] as $id => $name)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="{{ $model }}.{{ $kind }}" value="{{ $id }}" class="rounded border-slate-300"> <span>{{ $name }}</span></label>
                @empty
                    <p class="text-xs text-slate-500">Nothing to choose yet.</p>
                @endforelse
            </div>
        </fieldset>
    @endif
@endforeach
