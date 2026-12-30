{{-- The steps of a workflow or of one special case. Needs: $path (Livewire path), $steps, $case (index or null), $types, $people, $roles, $canEdit. --}}
@php $caseArg = $case === null ? 'null' : $case; @endphp
<ol class="space-y-3">
    @foreach ($steps as $i => $step)
        <li class="rounded-lg border border-slate-200 bg-white p-4" wire:key="{{ $path }}-{{ $i }}-{{ count($steps) }}">
            <div class="mb-3 flex items-center justify-between gap-2">
                <p class="flex items-center gap-2 text-sm font-semibold text-slate-900"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-xs text-white">{{ $i + 1 }}</span> Step {{ $i + 1 }}</p>
                @if ($canEdit)
                    <span class="flex gap-1">
                        @if ($i > 0)<button type="button" wire:click="moveStep({{ $i }}, {{ $caseArg }})" class="btn px-2 py-1 text-xs">Move up</button>@endif
                        @if (count($steps) > 1)<button type="button" wire:click="removeStep({{ $i }}, {{ $caseArg }})" class="btn px-2 py-1 text-xs text-red-700">Remove</button>@endif
                    </span>
                @endif
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['' => 'Approver', 'fallback_' => 'Backup, if nobody is found'] as $prefix => $label)
                    @php $f = "$path.$i.$prefix"; $id = str_replace('.', '-', $f); @endphp
                    <div class="min-w-0 space-y-2">
                        <div>
                            <label class="label" for="{{ $id }}type">{{ $label }}</label>
                            <select id="{{ $id }}type" wire:model.live="{{ $f }}type" class="input" @disabled(! $canEdit)>
                                @if ($prefix)<option value="">Super Admin</option>@endif
                                @foreach ($types as $key => $text) @if (! $prefix || $key !== 'super_admin')<option value="{{ $key }}">{{ $text }}</option>@endif @endforeach
                            </select>
                            @error($f.'type')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        @if ($step[$prefix.'type'] === 'specific_employee')
                            <div>
                                <label class="label" for="{{ $id }}employee">Employee</label>
                                <select id="{{ $id }}employee" wire:model.live="{{ $f }}employee_id" class="input" @disabled(! $canEdit)><option value="">Choose…</option>@foreach ($people->whereNotNull('user_id') as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select>
                                @error($f.'employee_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                        @elseif ($step[$prefix.'type'] === 'system_role')
                            <div>
                                <label class="label" for="{{ $id }}role">Role</label>
                                <select id="{{ $id }}role" wire:model.live="{{ $f }}role_id" class="input" @disabled(! $canEdit)><option value="">Choose…</option>@foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                                @error($f.'role_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </li>
    @endforeach
</ol>
@error($path)<p class="error">{{ $message }}</p>@enderror
@if ($canEdit && count($steps) < config('approvals.max_steps'))
    <button type="button" wire:click="addStep({{ $caseArg }})" class="btn mt-3">+ Add step</button>
@endif
