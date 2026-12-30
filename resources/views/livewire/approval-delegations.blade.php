<div>
    @php
        $switch = 'relative h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]';
        $canForm = auth()->user()->can('delegations.create') || auth()->user()->can('delegations.update');
        $sub = fn ($u, $withDept = true) => ($u->role?->name ?? '').($withDept && ($d = $people->get($u->id)?->department?->name) ? ' - '.$d : '');
        $leave = ['active' => ['On Leave', 'bg-amber-100 text-amber-900'], 'scheduled' => ['Upcoming Leave', 'bg-violet-100 text-violet-800'], 'standby' => ['At work', 'bg-slate-100 text-slate-600'], 'ended' => ['Back at work', 'bg-slate-100 text-slate-600'], 'off' => ['Rule off', 'bg-slate-100 text-slate-600']];
    @endphp
    <x-page-header title="Leave Sync & Approval Delegation" subtitle="Manage out-of-office status and automatic approval fallback rules during approved leave." :crumbs="['Approval Workflows', 'Approval Delegation']">
        @can('delegations.create')<button type="button" wire:click="newRule" class="btn-primary">+ Create Delegation Rule</button>@endcan
        @can('audit.view')<a href="{{ route('audit', ['search' => 'Delegation']) }}" wire:navigate class="btn">View Audit Log</a>@endcan
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="card p-4"><p class="text-sm text-slate-600">Currently On Leave (Approvers)</p><p class="mt-1 text-xl font-bold text-slate-900 xl:text-3xl">{{ $stats['out'] }}</p><p class="text-sm text-slate-500">Active managers on approved leave</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Active Delegations</p><p class="mt-1 text-xl font-bold text-slate-900 xl:text-3xl">{{ $stats['active'] }}</p><p class="text-sm text-slate-500">Currently routing to backups{{ $stats['scheduled'] ? ' · '.$stats['scheduled'].' scheduled' : '' }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Auto-Fallback Triggered</p><p class="mt-1 text-xl font-bold text-slate-900 xl:text-3xl">{{ $stats['escalated'] }} {{ \Illuminate\Support\Str::plural('Request', $stats['escalated']) }}</p><p class="text-sm text-slate-500">Auto-routed this month</p></div>
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card min-w-0 p-0">
            <div class="overflow-x-auto">
                <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="th">Approver</th>
                            <th scope="col" class="th">Leave Period</th>
                            <th scope="col" class="th">Leave Status</th>
                            <th scope="col" class="th">Auto-Fallback / Delegate To</th>
                            <th scope="col" class="th">Scope of Delegation</th>
                            <th scope="col" class="th">Status</th>
                            <th scope="col" class="th">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($delegations as $d)
                            @php $state = $d->state(); @endphp
                            <tr wire:key="dg-{{ $d->id }}" class="align-middle">
                                <td class="td stack-title"><x-person :employee="$people->get($d->approver_id)" :name="$d->approver->name" :sub="$sub($d->approver)" /></td>
                                <td class="td whitespace-nowrap" data-label="Leave period">@php $away = $d->leave(); [$first, $last] = $away ? [$away->start_date, $away->end_date] : [$d->starts_on, $d->ends_on]; @endphp
                                    @if ($last)<span>{{ $first->format('M d, Y') }} –<br class="hidden xl:inline"> {{ $last->format('M d, Y') }}<span class="block text-xs text-slate-500">{{ $first->diffInDays($last) + 1 }} Days</span></span>@else<span>No approved leave</span>@endif
                                    @if ($d->sync_leave)<span class="block text-xs text-slate-500">Follows approved leave</span>@endif</td>
                                <td class="td" data-label="Leave status"><span class="badge {{ $leave[$state][1] }}">{{ $leave[$state][0] }}</span></td>
                                <td class="td" data-label="Delegate"><x-person :employee="$people->get($d->delegate_id)" :name="$d->delegate->name" :sub="$sub($d->delegate, false)" /></td>
                                <td class="td" data-label="Scope"><span class="badge bg-slate-100 text-slate-700">{{ $this->scopeLabel($d->scope) }}</span></td>
                                <td class="td" data-label="Status">
                                    <span @class(['badge', 'bg-emerald-100 text-emerald-800' => $state === 'active', 'bg-sky-100 text-sky-800' => $state === 'scheduled', 'bg-slate-200 text-slate-600' => in_array($state, ['standby', 'ended', 'off'], true)])>{{ ['active' => 'Active', 'scheduled' => 'Scheduled', 'standby' => 'Waiting for leave', 'ended' => 'Ended', 'off' => 'Switched off'][$state] }}</span>
                                </td>
                                <td class="td stack-actions">
                                    @can('delegations.update')
                                        @if ($state !== 'ended')
                                            <div class="flex items-center justify-end gap-2">
                                                <button type="button" wire:click="open({{ $d->id }})" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-[var(--brand)] hover:underline" aria-label="Edit delegation of {{ $d->approver->name }}">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                                    Edit
                                                </button>
                                                <x-row-menu :label="'More actions for '.$d->approver->name">
                                                    <button type="button" wire:click="toggle({{ $d->id }})" role="menuitem" class="block w-full px-3 py-2 text-left hover:bg-slate-50">{{ $d->is_active ? 'Switch off' : 'Switch on' }}</button>
                                                </x-row-menu>
                                            </div>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="td py-10 text-center text-slate-500">No delegation rules yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if ($canForm)
            <x-dock-panel title="Configure Auto-Delegation" subtitle="Define fallback rules when an approver is out of office." close="close" :open="$panel" :always="true">
                <form id="dg-form" wire:submit="save" class="space-y-4">
                    <label class="flex cursor-pointer items-center justify-between gap-4">
                        <span class="text-sm font-medium text-slate-800">Sync automatically with Approved Leave</span>
                        <input type="checkbox" wire:model.live="syncLeave" class="peer sr-only" role="switch" aria-describedby="dg-sync-hint">
                        <span aria-hidden="true" class="{{ $switch }}"></span>
                    </label>
                    <p id="dg-sync-hint" class="-mt-3 text-xs text-slate-500">The delegate covers on every day the approver is on approved leave. No dates to set.</p>
                    <div>
                        <label class="label" for="dg-approver">Primary Approver <span class="text-red-600" aria-hidden="true">*</span></label>
                        <select id="dg-approver" wire:model.live="approverId" class="input" required>
                            <option value="">Choose an approver</option>
                            @foreach ($approvers as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role?->name }})</option>@endforeach
                        </select>
                        @error('approverId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="dg-delegate">Delegate To <span class="text-red-600" aria-hidden="true">*</span></label>
                        <select id="dg-delegate" wire:model.live="delegateId" class="input" required>
                            <option value="">Choose a delegate</option>
                            @foreach ($users->where('id', '!=', $approverId) as $u)<option value="{{ $u->id }}">{{ $u->name }}{{ $people->get($u->id)?->position ? ' - '.$people->get($u->id)->position->name : ' ('.$u->role?->name.')' }}</option>@endforeach
                        </select>
                        @error('delegateId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div @class(['grid gap-4 sm:grid-cols-2', 'hidden' => $syncLeave])>
                        <div>
                            <label class="label" for="dg-start">From <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="dg-start" type="date" wire:model="startsOn" class="input" @required(! $syncLeave)>
                            @error('startsOn')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="dg-end">Until <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="dg-end" type="date" wire:model="endsOn" class="input" @required(! $syncLeave)>
                            @error('endsOn')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="rounded-lg border border-amber-200 bg-gradient-to-br from-sky-50 to-amber-50 p-3 text-sm text-slate-800" role="status">
                        <p class="font-semibold">Fallback Rule Preview</p>
                        <p class="mt-1">If the delegate is also on leave, escalate to {{ $fallbackTo ?? 'the Department Head, then HR approvers' }}.</p>
                        @if ($preview)<p class="mt-1 text-xs text-slate-600">{{ $preview }}</p>@endif
                    </div>
                    <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-800"><input type="checkbox" wire:model="notify" class="h-4 w-4 accent-[var(--brand)]"> Notify Delegate in the app</label>
                    <div>
                        <label class="label" for="dg-scope">Scope of Authority</label>
                        <select id="dg-scope" wire:model="scope" class="input">
                            <option value="all">All Approvals (that can be delegated)</option>
                            @foreach ($workflows as $key => $w)<option value="{{ $key }}">{{ $w['label'] }} only</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">The delegate sees only what the approver could see, and only for these dates.</p>
                        @error('scope')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </form>
                <x-slot:footer>
                    <button type="submit" form="dg-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Save Rule</button>
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                </x-slot:footer>
            </x-dock-panel>
        @endif
    </div>
</div>
