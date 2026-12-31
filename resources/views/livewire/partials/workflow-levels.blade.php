{{-- The levels of one path. $levels, $path (wire:model path), $case (number of the special case or null). --}}
<ol class="space-y-3">
    @foreach ($levels as $n => $level)
        <li class="rounded-lg border border-slate-200 p-4" wire:key="{{ $path }}-{{ $n }}-{{ count($levels) }}">
            <div class="mb-3 flex items-center justify-between gap-2"><p class="font-semibold text-slate-900"><span>Level</span> {{ $n + 1 }}</p>
                @if ($canEdit && count($levels) > 1)<button type="button" class="text-sm font-medium text-red-700 hover:underline" wire:click="removeLevel({{ $n }}{{ $case === null ? '' : ', '.$case }})">Remove level</button>@endif</div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['' => 'Approver', 'fallback_' => 'Backup approver'] as $prefix => $title)
                    @php $id = str_replace('.', '-', "$path-$n-$prefix"); $type = $level[$prefix.'type'] ?? null; @endphp
                    <div><label class="label" for="{{ $id }}t">{{ $title }}</label>
                        <select id="{{ $id }}t" wire:model.live="{{ $path }}.{{ $n }}.{{ $prefix }}type" class="input" @disabled(! $canEdit)>@if ($prefix)<option value="">No backup</option>@endif @foreach (config('approvals.approver_types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        @error("$path.$n.{$prefix}type")<p class="error">{{ $message }}</p>@enderror
                        @if ($type === 'specific_employee')
                            <select wire:model.live="{{ $path }}.{{ $n }}.{{ $prefix }}employee_id" class="input mt-2" aria-label="Specific user" @disabled(! $canEdit)><option value="">Choose a person…</option>@foreach ($employees->whereNotNull('user_id') as $e)<option value="{{ $e->id }}">{{ $e->display_name }}</option>@endforeach</select>
                            @error("$path.$n.{$prefix}employee_id")<p class="error">{{ $message }}</p>@enderror
                        @elseif ($type === 'system_role')
                            <select wire:model.live="{{ $path }}.{{ $n }}.{{ $prefix }}role_id" class="input mt-2" aria-label="Specific role" @disabled(! $canEdit)><option value="">Choose a role…</option>@foreach ($roles as $rid => $l)<option value="{{ $rid }}">{{ $l }}</option>@endforeach</select>
                            @error("$path.$n.{$prefix}role_id")<p class="error">{{ $message }}</p>@enderror
                        @elseif ($type === 'group')
                            <select wire:model.live="{{ $path }}.{{ $n }}.{{ $prefix }}group" class="input mt-2" aria-label="Approval group" @disabled(! $canEdit)>@foreach (config('approvals.groups') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        @endif</div>
                @endforeach
                @if (in_array('group', [$level['type'] ?? null, $level['fallback_type'] ?? null], true))
                    <div><label class="label" for="{{ $path }}{{ $n }}g">Group decision</label><select id="{{ $path }}{{ $n }}g" wire:model.live="{{ $path }}.{{ $n }}.group_mode" class="input" @disabled(! $canEdit)>@foreach (config('approvals.group_modes') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                @endif
                <div><label class="label" for="{{ $path }}{{ $n }}h">Escalate after (hours)</label><input id="{{ $path }}{{ $n }}h" type="number" min="1" max="720" wire:model.live.debounce.500ms="{{ $path }}.{{ $n }}.hours" class="input" @disabled(! $canEdit)>@error("$path.$n.hours")<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="{{ $path }}{{ $n }}e">Escalation authority</label><select id="{{ $path }}{{ $n }}e" wire:model.live="{{ $path }}.{{ $n }}.escalate_to" class="input" @disabled(! $canEdit)>@foreach (config('approvals.escalate_to') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            </div>
        </li>
    @endforeach
</ol>
@if ($canEdit && count($levels) < config('approvals.max_steps'))<button type="button" class="btn mt-3" wire:click="addLevel({{ $case ?? '' }})">Add approval level</button>@endif
