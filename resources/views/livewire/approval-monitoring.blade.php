<div>
    <x-page-header title="Approval monitoring" subtitle="Every request on its way: who has it, for how long, and what is stuck." :crumbs="['Settings', 'Workflows', 'Approval monitoring']" />
    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach (['waiting' => ['Waiting', 'Not decided yet'], 'overdue' => ['Overdue', 'Past the SLA limit'], 'blocked' => ['Blocked', 'Nobody can decide it'], 'decided' => ['Decided', 'In the last 30 days']] as $key => [$label, $hint])
            <button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}" @class(['stat text-left', 'ring-2 ring-[var(--brand)]' => $tab === $key])>
                <span class="stat-label block">{{ $label }}</span>
                <span @class(['stat-value block', 'text-red-700' => in_array($key, ['overdue', 'blocked'], true) && $counts[$key] > 0])>{{ $counts[$key] }}</span>
                <span class="stat-hint block">{{ $hint }}</span>
            </button>
        @endforeach
    </div>

    <div class="mb-3 flex flex-wrap gap-3">
        <div><label class="sr-only" for="mon-s">Search by employee</label><input id="mon-s" type="search" wire:model.live.debounce.300ms="search" placeholder="Employee name or ID" class="input w-64 max-w-full"></div>
        <div><label class="sr-only" for="mon-w">Kind of request</label><select id="mon-w" wire:model.live="workflow" class="input"><option value="">All kinds</option>@foreach ($workflows as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
    </div>

    <div class="card overflow-x-auto p-0">
        <table class="stack-table w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Request</th><th class="th">{{ $tab === 'decided' ? 'Decided by' : 'With' }}</th><th class="th">Step</th><th class="th">{{ $tab === 'decided' ? 'Result' : 'Waiting' }}</th><th class="th text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $a)
                    @php $card = $cards[$a->workflow][$a->subject_id] ?? []; @endphp
                    <tr wire:key="mon-{{ $a->id }}">
                        <td class="td stack-title"><p class="font-medium text-slate-900">{{ $a->employee?->display_name }}</p><p class="text-xs text-slate-500">{{ $a->employee?->employee_code }}</p></td>
                        <td class="td" data-label="Request"><p>{{ $workflows[$a->workflow] ?? $a->workflow }}</p><p class="max-w-xs text-xs text-slate-500">{{ collect([$card['Request'] ?? null, $card['Dates'] ?? null, $card['Change'] ?? null])->filter()->implode(' · ') }}</p></td>
                        <td class="td" data-label="{{ $tab === 'decided' ? 'Decided by' : 'With' }}">
                            @if ($tab === 'decided')
                                {{ $a->decider?->name ?? 'System' }}@if ($a->note)<p class="max-w-xs text-xs text-slate-500">{{ $a->note }}</p>@endif
                            @elseif ($a->deciders->isEmpty())
                                <span class="badge bg-red-100 text-red-800">Blocked</span><p class="mt-1 text-xs text-slate-500">{{ $routing->label($a) }}</p>
                            @else
                                {{ $routing->label($a) }}<p class="text-xs text-slate-500">{{ $a->deciders->pluck('name')->take(3)->implode(', ') }}{{ $a->deciders->count() > 3 ? ' +'.($a->deciders->count() - 3) : '' }}</p>
                            @endif
                        </td>
                        <td class="td whitespace-nowrap" data-label="Step">{{ $a->step }} of {{ max(1, count($a->route ?? [])) }}</td>
                        <td class="td whitespace-nowrap" data-label="{{ $tab === 'decided' ? 'Result' : 'Waiting' }}">
                            @if ($tab === 'decided')
                                <span @class(['badge', 'bg-green-100 text-green-800' => $a->status === 'approved', 'bg-red-100 text-red-800' => $a->status === 'rejected'])>{{ $a->status === 'approved' ? 'Approved' : 'Rejected' }}</span><p class="text-xs text-slate-500">{{ $a->decided_at?->format('d M Y') }}</p>
                            @else
                                <span @class(['font-medium text-red-700' => $a->overdue])>{{ $a->waited >= 48 ? intdiv($a->waited, 24).' days' : $a->waited.' h' }}</span>
                                @if ($a->overdue)<p class="text-xs text-red-700">Overdue</p>@endif
                                @if ($a->waitsForInfo())<p class="text-xs text-slate-500">Waiting for the employee's answer</p>@endif
                            @endif
                        </td>
                        <td class="td stack-actions text-right">
                            @if ($tab !== 'decided')
                                <div class="flex flex-wrap justify-end gap-1">
                                    @if ($routing->mayManage($me, $a, 'reassign'))
                                        @if ($a->deciders->isNotEmpty())<button type="button" wire:click="remind({{ $a->id }})" class="btn px-2.5 py-1 text-xs">Remind</button>@endif
                                        <button type="button" wire:click="open({{ $a->id }}, 'reassign')" class="btn px-2.5 py-1 text-xs">Reassign</button>
                                    @endif
                                    @if ($routing->mayOverride($me, $a))
                                        <button type="button" wire:click="open({{ $a->id }}, 'approve')" class="btn px-2.5 py-1 text-xs">Approve now</button>
                                        <button type="button" wire:click="open({{ $a->id }}, 'reject')" class="btn px-2.5 py-1 text-xs text-red-700">Reject now</button>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td stack-title py-10 text-center text-slate-500">Nothing here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>

    @if ($item)
        <x-modal :title="['reassign' => 'Give this request to someone else', 'approve' => 'Approve over the approver', 'reject' => 'Reject over the approver'][$action]" close="close" wire:key="mon-modal">
            <form wire:submit="{{ $action === 'reassign' ? 'reassign' : 'override' }}" class="space-y-4 px-6 py-5">
                <p class="text-sm text-slate-700"><span class="font-medium">{{ $item->employee->display_name }}</span> · {{ $workflows[$item->workflow] ?? '' }} · now with {{ $routing->label($item) }}</p>
                @if ($action === 'reassign')
                    <div><label class="label" for="mon-to">New approver</label>
                        <select id="mon-to" wire:model="toUser" class="input"><option value="">Choose…</option>@foreach ($candidates as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                        @error('toUser')<p class="error">{{ $message }}</p>@enderror</div>
                @else
                    <p class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">This decides the request for good and skips any steps left. It is written to the audit log as an override.</p>
                @endif
                <div><label class="label" for="mon-r">Reason</label><textarea id="mon-r" rows="3" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">{{ ['reassign' => 'Reassign', 'approve' => 'Approve', 'reject' => 'Reject'][$action] }}</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
