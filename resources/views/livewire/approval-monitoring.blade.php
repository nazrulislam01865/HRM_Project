<div>
    <x-page-header title="Approval Monitoring" subtitle="Every request, who has it now, and what is late or stuck." :crumbs="['Access and approval', 'Approval Monitoring']">
        @can('delegations.view')<a href="{{ route('delegations') }}" wire:navigate class="btn">Manage delegation</a>@endcan
        <a href="{{ route('my-requests', ['new' => 1]) }}" wire:navigate class="btn-primary">New request</a>
    </x-page-header>
    @unless ($item)@include('livewire.leave.flash')@endunless
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['pending' => 'Pending', 'overdue' => 'Overdue', 'blocked' => 'Blocked', 'approved' => 'Approved'] as $k => $l)<button type="button" wire:click="$set('status', '{{ $status === $k ? '' : $k }}')" @class(['stat p-4 text-left hover:border-[var(--brand)]', 'border-[var(--brand)]' => $status === $k])><span class="stat-label block">{{ $l }}</span><span class="stat-value block">{{ $counts[$k] }}</span></button>@endforeach
    </div>
    <section class="card overflow-hidden p-0">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:max-w-2xl">
            <div><label class="label" for="ms">Status</label><select id="ms" wire:model.live="status" class="input"><option value="">All</option>@foreach (\App\Services\SlaEngine::STATES as $k => $l)@if ($k !== 'draft')<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach</select></div>
            <div><label class="label" for="mm">Module</label><select id="mm" wire:model.live="module" class="input"><option value="">All modules</option>@foreach ($modules as $m)<option>{{ $m }}</option>@endforeach</select></div>
        </div>
        <div class="overflow-x-auto">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Request</th><th class="th">Employee</th><th class="th">Current approver</th><th class="th">Level</th><th class="th">Waiting</th><th class="th">Status</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $a)
                        <tr wire:key="m-{{ $a->id }}"><td class="td stack-title"><span class="font-medium text-slate-900">{{ $a->processLabel() }}</span><span class="block text-xs font-normal text-slate-500">{{ $cards[$a->workflow][$a->subject_id]['Request'] ?? '' }}</span></td>
                            <td class="td" data-label="Employee">{{ $a->about() }}</td><td class="td" data-label="Current approver">{{ $a->status === 'pending' ? $routing->label($a) : ($a->decider?->name ?? '—') }}</td>
                            <td class="td" data-label="Level">{{ $a->route ? $a->step.' / '.count($a->route) : '—' }}</td><td class="td whitespace-nowrap" data-label="Waiting">{{ $a->waited === null ? '—' : $a->waited.' h' }}</td><td class="td" data-label="Status">@include('livewire.partials.request-state', ['state' => $a->state])</td>
                            <td class="td stack-actions text-right"><button type="button" class="btn" wire:click="open({{ $a->id }})">Details</button></td></tr>
                    @empty
                        <tr><td colspan="7" class="td py-8 text-center text-slate-500">No request matches these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="border-t border-slate-200 p-3">{{ $rows->links() }}</div>@endif
    </section>

    @if ($item)
        <x-side-panel :title="$item->processLabel()" :subtitle="$item->about()" close="close" wide>
            @include('livewire.leave.flash')
            @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            <div class="mb-4">@include('livewire.partials.request-state', ['state' => $item->state])</div>
            <dl class="mb-5 divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">@foreach ($cards[$item->workflow][$item->subject_id] ?? [] as $label => $value)<div class="grid gap-1 px-3 py-2 sm:grid-cols-[10rem_minmax(0,1fr)]"><dt class="font-medium text-slate-700">{{ $label }}</dt><dd class="min-w-0 break-words">{{ $value }}</dd></div>@endforeach</dl>
            @if ($item->status === 'pending')
                <h3 class="mb-2 font-semibold text-slate-900">Resolved routing</h3>
                <dl class="mb-5 grid grid-cols-2 gap-3 text-sm"><div><dt class="text-slate-500">Rule</dt><dd class="font-medium">{{ $routing->stepLabel($item->level()) }}</dd></div><div><dt class="text-slate-500">Now with</dt><dd class="font-medium">{{ $routing->deciders($item)->pluck('name')->take(4)->implode(', ') ?: 'Nobody' }}</dd></div><div><dt class="text-slate-500">Escalate after</dt><dd class="font-medium">{{ $item->level()['hours'] }} h, now {{ $item->waited }} h</dd></div><div><dt class="text-slate-500">Escalation authority</dt><dd class="font-medium">{{ config('approvals.escalate_to')[$item->level()['escalate_to']] }}</dd></div></dl>
            @endif
            <h3 class="mb-2 font-semibold text-slate-900">Timeline</h3>@include('livewire.partials.request-timeline', ['rows' => $trail])
            @if ($manages || $overrides)
                <div class="mt-6 space-y-3 border-t border-slate-200 pt-4">
                    @if ($manages)<div><label class="label" for="mt">New approver</label><select id="mt" wire:model="toUser" class="input"><option value="">Choose…</option>@foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Only people whose role and scope allow this approval.</p>@error('toUser')<p class="error">{{ $message }}</p>@enderror</div>@endif
                    <div><label class="label" for="mr">Reason (required)</label><textarea id="mr" rows="2" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="flex flex-wrap gap-2">
                        @if ($manages)<button type="button" class="btn-primary" wire:click="reassign" wire:loading.attr="disabled">Reassign</button><button type="button" class="btn" wire:click="escalate" wire:loading.attr="disabled">Escalate now</button>@endif
                        @if ($overrides)<button type="button" class="btn" wire:click="override" wire:confirm="Approve this level in place of its approver?" wire:loading.attr="disabled">Override current level</button>@endif
                    </div>
                </div>
            @endif
        </x-side-panel>
    @endif
</div>
