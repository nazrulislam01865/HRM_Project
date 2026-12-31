<div>
    <x-page-header :title="$def['label']" :subtitle="$def['code'].' · '.$def['module']" :crumbs="['Access and approval', 'Approval Workflows', $def['label']]">
        <a href="{{ route('approval-rules') }}" wire:navigate class="btn">Back</a>
        @if ($canEdit)
            <button type="button" class="btn" wire:click="saveDraft" wire:loading.attr="disabled" @disabled(! $dirty)>Save draft</button>
            <button type="button" class="btn-primary" wire:click="publish" wire:confirm="Publish this approval setup? New requests use it; requests already sent keep their route." wire:loading.attr="disabled">Publish</button>
        @endif
    </x-page-header>
    @include('livewire.leave.flash')
    @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    <p class="mb-4 text-sm text-slate-600"><span class="badge {{ $rule->is_published ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $rule->is_published ? 'Published v'.$rule->version : 'Draft' }}</span>
        @if (! $rule->is_published)<span>Needs no approval until it is published.</span>@elseif ($rule->draft)<span>You are looking at a draft. The published version stays in effect.</span>@endif</p>

    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" aria-label="Workflow">
        @foreach (\App\Livewire\WorkflowEditor::TABS as $key => $label)<button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['tab whitespace-nowrap', 'tab-active' => $tab === $key]) @if ($tab === $key) aria-current="true" @endif>{{ $label }}</button>@endforeach
    </nav>

    @if ($tab === 'setup')
        <section class="card mb-5">
            <h2 class="mb-1 font-semibold text-slate-900">Normal approval path</h2>
            <p class="mb-4 flex flex-wrap items-center gap-2 text-sm text-slate-700">
                <span class="badge bg-slate-100 text-slate-700">Submitted</span>@foreach ($steps as $s)<span aria-hidden="true">›</span><span class="badge bg-blue-50 text-blue-800">{{ $routing->stepLabel(\App\Models\ApprovalRule::step($s)) }}</span>@endforeach<span aria-hidden="true">›</span><span class="badge bg-emerald-100 text-emerald-800">Approved</span>
            </p>
            @include('livewire.partials.workflow-levels', ['levels' => $steps, 'path' => 'steps', 'case' => null])
        </section>

        <section class="card mb-5">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-semibold text-slate-900">Special cases</h2><p class="text-sm text-slate-600">Use other approvers in some situations. The first one that fits is used.</p></div>
                @if ($canEdit)<button type="button" class="btn" wire:click="addCase">Add special case</button>@endif</div>
            <div class="space-y-4">
                @forelse ($cases as $i => $c)
                    <div class="rounded-lg border border-slate-300 p-4" wire:key="case-{{ $i }}-{{ count($cases) }}">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="font-semibold text-slate-900"><span>Special case</span> {{ $i + 1 }}</p>
                            @if ($canEdit)<div class="flex gap-2"><button type="button" class="btn" wire:click="shiftCase({{ $i }}, -1)" @disabled($loop->first)>Earlier</button><button type="button" class="btn" wire:click="shiftCase({{ $i }}, 1)" @disabled($loop->last)>Later</button><button type="button" class="btn text-red-700" wire:click="removeCase({{ $i }})">Remove</button></div>@endif</div>
                        <div class="mb-4 grid gap-3 sm:grid-cols-3">
                            <div><label class="label" for="cf{{ $i }}">When</label><select id="cf{{ $i }}" wire:model.live="cases.{{ $i }}.field" class="input" @disabled(! $canEdit)>@foreach (config('approvals.case_fields') as $k => $l)@if (in_array($process, ['leave', 'leave_cancel'], true) || ! str_starts_with($k, 'days_') && $k !== 'leave_type')<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach</select></div>
                            <div><label class="label" for="cv{{ $i }}">{{ str_starts_with($c['field'], 'days_') ? 'Days' : 'Value' }}</label>
                                @if (str_starts_with($c['field'], 'days_'))<input id="cv{{ $i }}" type="number" step="0.5" min="0.5" wire:model.live.debounce.500ms="cases.{{ $i }}.value" class="input" @disabled(! $canEdit)>
                                @else<select id="cv{{ $i }}" wire:model.live="cases.{{ $i }}.value" class="input" @disabled(! $canEdit)><option value="">Choose…</option>@foreach ($choices[$c['field']] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>@endif
                                @error("cases.$i.value")<p class="error">{{ $message }}</p>@enderror</div>
                            <div><label class="label" for="ca{{ $i }}">Then</label><select id="ca{{ $i }}" wire:model.live="cases.{{ $i }}.action" class="input" @disabled(! $canEdit)>@foreach (config('approvals.case_actions') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>@error("cases.$i.action")<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                        @include('livewire.partials.workflow-levels', ['levels' => $c['steps'], 'path' => "cases.$i.steps", 'case' => $i])
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No special cases. Every request takes the normal path.</p>
                @endforelse
            </div>
        </section>

        <details class="card" wire:ignore.self @if ($errors->has('settings.*')) open @endif>
            <summary class="cursor-pointer font-semibold text-slate-900">Advanced settings</summary>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="sa">Applicable to</label><select id="sa" wire:model.live="settings.applies" class="input" @disabled(! $canEdit)>@foreach (config('approvals.applies') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    @php $lists = ['departments' => $choices['department'], 'offices' => $choices['offices'], 'employees' => $employees->pluck('display_name', 'id')]; @endphp
                    @if (isset($lists[$settings['applies']]))
                        <div class="mt-2 max-h-40 space-y-1 overflow-y-auto rounded-md border border-slate-200 p-2" wire:key="sv-{{ $settings['applies'] }}">@foreach ($lists[$settings['applies']] as $k => $l)<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="settings.applies_values" value="{{ $k }}" class="rounded border-slate-300" @disabled(! $canEdit)> <span>{{ $l }}</span></label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">Everyone else takes the standard path of this process.</p>
                        @error('settings.applies_values')<p class="error">{{ $message }}</p>@enderror
                    @endif</div>
                <div><label class="label" for="sf">Effective from</label><input id="sf" type="date" wire:model.live="settings.from" class="input" @disabled(! $canEdit)><p class="mt-1 text-xs text-slate-500">Empty means as soon as it is published.</p>@error('settings.from')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="sm">No eligible approver</label><select id="sm" wire:model.live="settings.missing" class="input" @disabled(! $canEdit)>@foreach (config('approvals.missing') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div><label class="label" for="sr">On rejection</label><select id="sr" wire:model.live="settings.reject" class="input" @disabled(! $canEdit)>@foreach (config('approvals.reject') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Returned: the requester can create a new request from the rejected one. Closed: they cannot.</p></div>
                <fieldset class="space-y-2 text-sm sm:col-span-2"><legend class="label">Safeguards</legend>
                    <label class="flex items-center gap-2"><input type="checkbox" checked disabled class="rounded border-slate-300"> <span>Prevent self-approval (always on)</span></label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="settings.duplicate" class="rounded border-slate-300" @disabled(! $canEdit)> <span>Ask the same person only once when two levels in a row lead to them</span></label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="settings.escalate" class="rounded border-slate-300" @disabled(! $canEdit)> <span>Escalate overdue approvals automatically</span></label>
                </fieldset>
            </div>
        </details>
    @elseif ($tab === 'test')
        <section class="card mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label" for="te">Employee</label><select id="te" wire:model.live="testEmployee" class="input">@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->display_name }}</option>@endforeach</select></div>
            @if (in_array($process, ['leave', 'leave_cancel'], true))
                <div><label class="label" for="td">Leave days</label><input id="td" type="number" min="0.5" step="0.5" wire:model.live.debounce.400ms="testDays" class="input"></div>
                <div><label class="label" for="tl">Leave type</label><select id="tl" wire:model.live="testType" class="input"><option value="">Any</option>@foreach ($choices['leave_type'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            @endif
            <div><label class="label" for="ta">Unavailable approver</label><select id="ta" wire:model.live="testAway" class="input"><option value="">Nobody</option>@foreach ($employees->whereNotNull('user_id') as $e)<option value="{{ $e->user_id }}">{{ $e->display_name }}</option>@endforeach</select></div>
        </section>
        @if ($result)
            @php $blocked = collect($result['levels'])->contains('found', false); @endphp
            <p @class(['mb-4 rounded-lg px-4 py-2 text-sm', 'bg-red-50 text-red-800' => $blocked, 'bg-emerald-50 text-emerald-800' => ! $blocked]) role="status">{{ $blocked ? 'This request would be held: a level has no eligible approver.' : 'Every level has an eligible approver.' }}</p>
            @unless ($result['applies'])<p class="mb-4 text-sm text-slate-600">This setup does not apply to this employee, so the standard path is used.</p>@endunless
            @if ($result['special'])<p class="mb-4 text-sm text-slate-600">A special case fits this request.</p>@endif
            <section class="card overflow-x-auto p-0">
                <table class="table-stack w-full text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Level</th><th class="th">Authority</th><th class="th">Resolved approver</th><th class="th">Result</th><th class="th">Reason</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($result['levels'] as $l)
                            <tr><td class="td stack-title">{{ $loop->iteration }}</td><td class="td" data-label="Authority">{{ $l['type'] }}</td><td class="td font-medium text-slate-900" data-label="Resolved approver">{{ $l['who'] }}</td>
                                <td class="td" data-label="Result"><span class="badge {{ ! $l['found'] ? 'bg-red-100 text-red-800' : ($l['skipped'] ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-800') }}">{{ ! $l['found'] ? 'Blocked' : ($l['skipped'] ? 'Skipped' : 'Ready') }}</span></td><td class="td" data-label="Reason">{{ $l['why'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <p class="mt-2 text-xs text-slate-500">Tests what is on the setup tab, also before it is saved. No request is created.</p>
        @else<p class="card text-sm text-slate-500">Choose an employee.</p>@endif
    @else
        <section class="card overflow-x-auto p-0">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Version</th><th class="th">Published</th><th class="th">Approval path</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($versions as $v)
                        <tr wire:key="v-{{ $v->id }}"><td class="td stack-title font-medium">v{{ $v->version }}</td><td class="td" data-label="Published">{{ $v->created_at->format('d M Y, H:i') }}</td><td class="td" data-label="Approval path">{{ collect($v->definition['steps'])->map(fn ($s) => $routing->stepLabel(\App\Models\ApprovalRule::step($s)))->implode(' › ') }}</td><td class="td stack-actions text-right"><button type="button" class="btn" wire:click="showVersion({{ $v->id }})">Details</button></td></tr>
                    @empty
                        <tr><td colspan="4" class="td py-8 text-center text-slate-500">The standard path is in use. Each version you publish is kept here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        @if ($shown)
            @php $d = \App\Models\ApprovalRule::clean($shown->definition); $say = fn ($s) => $routing->stepLabel($s).($s['fallback_type'] ? ', backup '.$routing->stepLabel($s, 'fallback_') : '').', '.$s['hours'].' h, then '.config('approvals.escalate_to')[$s['escalate_to']]; @endphp
            <x-side-panel :title="'Version '.$shown->version" close="showVersion">
                <ol class="list-decimal space-y-1 pl-5 text-sm">@foreach ($d['steps'] as $s)<li>{{ $say($s) }}</li>@endforeach</ol>
                @foreach ($d['cases'] as $c)<div class="mt-4 text-sm"><p class="font-semibold text-slate-900">{{ config('approvals.case_fields')[$c['field']] }} {{ $choices[$c['field']][$c['value']] ?? $c['value'] }}: {{ config('approvals.case_actions')[$c['action']] }}</p><ol class="list-decimal pl-5">@foreach ($c['steps'] as $s)<li>{{ $say($s) }}</li>@endforeach</ol></div>@endforeach
                <dl class="mt-4 space-y-1 text-sm"><div class="flex justify-between gap-3"><dt>Applicable to</dt><dd>{{ config('approvals.applies')[$d['settings']['applies']] }}</dd></div><div class="flex justify-between gap-3"><dt>Effective from</dt><dd>{{ $d['settings']['from'] ?: 'When published' }}</dd></div><div class="flex justify-between gap-3"><dt>No eligible approver</dt><dd>{{ config('approvals.missing')[$d['settings']['missing']] }}</dd></div><div class="flex justify-between gap-3"><dt>On rejection</dt><dd>{{ config('approvals.reject')[$d['settings']['reject']] }}</dd></div></dl>
            </x-side-panel>
        @endif
    @endif
</div>
