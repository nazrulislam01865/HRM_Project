<div>
    @php
        $panelOpen = $editing || $mode !== '';
        $statusTone = fn ($s) => match ($s) { 'active' => 'bg-emerald-100 text-emerald-800', 'on_leave' => 'bg-amber-100 text-amber-800', default => 'bg-slate-200 text-slate-700' };
        $field = fn ($p) => $p->display_name.($p->position ? ' - '.$p->position->name : '');
    @endphp
    <x-page-header title="Employee Reporting Line Setup" subtitle="Define reporting hierarchy, line managers, dotted-line managers, and fallback approvers for the organization." :crumbs="['Core HR', 'Employees', 'Reporting & Hierarchy']">
        @can('reporting_lines.export')
            <button type="button" wire:click="export" class="btn">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                Export Hierarchy
            </button>
        @endcan
        @can('reporting_lines.update')
            <button type="button" wire:click="assign" class="btn-primary">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Assign Reporting Manager{{ $selected ? " (".count($selected).")" : "" }}
            </button>
        @endcan
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div @class(['grid items-start gap-4', 'xl:grid-cols-[minmax(0,1fr)_22rem]' => $panelOpen])>
        <div class="min-w-0">
            <section class="card mb-4 p-4" aria-label="Filters">
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="label" for="rl-search">Search</label>
                        <input id="rl-search" type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="Name, ID or email">
                    </div>
                    <div>
                        <label class="label" for="rl-dept">Department</label>
                        <select id="rl-dept" wire:model.live="departmentFilter" class="input">
                            <option value="">All departments</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="rl-show">Show</label>
                        <select id="rl-show" wire:model.live="show" class="input">
                            <option value="">Everyone</option>
                            <option value="no_manager">No line manager yet</option>
                            <option value="dotted">Has a dotted-line manager</option>
                        </select>
                    </div>
                </div>
            </section>

            <section class="card p-0">
                @can('reporting_lines.update')
                    @if ($selected)
                        <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-2.5" role="status">
                            <span class="text-sm text-slate-700">{{ count($selected) }} selected</span>
                            <button type="button" wire:click="assign" class="btn-primary px-3 py-1.5 text-sm">Assign one manager to them</button>
                            <button type="button" wire:click="$set('selected', [])" class="text-sm text-slate-600 hover:underline">Clear</button>
                        </div>
                    @endif
                @endcan
                <div class="overflow-x-auto">
                    <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                @can('reporting_lines.update')
                                    <th scope="col" class="th w-10"><input type="checkbox" wire:click="selectPage" class="h-4 w-4 accent-[var(--brand)]" aria-label="Select everyone on this page"></th>
                                @endcan
                                <th scope="col" class="th">Employee</th>
                                <th scope="col" class="th">Department &amp; Designation</th>
                                <th scope="col" class="th">Primary Reporting Manager (Line Manager)</th>
                                <th scope="col" class="th">Secondary / Dotted-Line Manager</th>
                                <th scope="col" class="th">Effective Date</th>
                                <th scope="col" class="th">Status</th>
                                <th scope="col" class="th">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($employees as $e)
                                <tr wire:key="rl-{{ $e->id }}" class="align-middle">
                                    @can('reporting_lines.update')
                                        <td class="td" data-label="Select"><input type="checkbox" wire:model.live="selected" value="{{ $e->id }}" class="h-4 w-4 accent-[var(--brand)]" aria-label="Select {{ $e->display_name }}"></td>
                                    @endcan
                                    <td class="td stack-title">
                                        <x-person :employee="$e" :sub="$e->employee_code" />
                                        <span class="block pl-12 text-xs text-slate-500">{{ $e->work_email }}</span>
                                    </td>
                                    <td class="td" data-label="Department"><span>{{ $e->department?->name ?? '—' }}<span class="block text-xs text-slate-500">{{ $e->position?->name }}</span></span></td>
                                    <td class="td" data-label="Line manager">
                                        @if ($e->manager)<span>{{ $e->manager->display_name }}<span class="block text-xs text-slate-500">({{ $e->manager->position?->name }})</span></span>
                                        @else<span class="badge bg-amber-100 text-amber-800">Not set</span>@endif
                                    </td>
                                    <td class="td" data-label="Dotted-line">
                                        @if ($e->secondaryManager)<span>{{ $e->secondaryManager->display_name }}<span class="block text-xs text-slate-500">({{ $e->secondaryManager->position?->name }})</span></span>
                                        @else<span class="text-slate-500">None</span>@endif
                                    </td>
                                    <td class="td whitespace-nowrap" data-label="Effective">{{ $e->reporting_effective_date?->format('M d, Y') ?? '—' }}</td>
                                    <td class="td" data-label="Status"><span class="badge {{ $statusTone($e->status) }}">{{ \App\Livewire\EmployeeDirectory::statusLabel($e->status) }}</span></td>
                                    <td class="td stack-actions">
                                        <div class="flex items-center justify-end gap-2">
                                            @can('reporting_lines.update')
                                                <button type="button" wire:click="edit({{ $e->id }})" class="whitespace-nowrap text-sm font-medium text-[var(--brand)] hover:underline" aria-label="Edit reporting line of {{ $e->display_name }}">Edit Line</button>
                                            @endcan
                                            <x-row-menu :label="'More actions for '.$e->display_name">
                                                @can('view', $e)<a href="{{ route('employees.show', $e) }}" wire:navigate role="menuitem" class="block px-3 py-2 hover:bg-slate-50">View profile</a>@endcan
                                                @can('audit.view')<a href="{{ route('audit', ['search' => $e->employee_code]) }}" wire:navigate role="menuitem" class="block px-3 py-2 hover:bg-slate-50">View audit trail</a>@endcan
                                            </x-row-menu>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="td py-10 text-center text-slate-500">Nobody matches these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-4 py-3">{{ $employees->links() }}</div>
            </section>
        </div>

        @if ($editing)
            <x-dock-panel title="Update Reporting Line" close="close">
                <form id="rl-form" wire:submit="save" class="space-y-5">
                    <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <x-avatar :employee="$editing" size="h-12 w-12" />
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900">{{ $editing->display_name }} ({{ $editing->employee_code }})</p>
                            <p class="truncate text-sm text-slate-600">{{ $editing->position?->name }} • {{ $editing->department?->name }}</p>
                        </div>
                    </div>
                    <div>
                        <label class="label" for="rl-primary">Primary Reporting Manager (Line Manager)</label>
                        <select id="rl-primary" wire:model.live="primaryId" class="input">
                            <option value="">No line manager</option>
                            @foreach ($people->where('id', '!=', $editing->id)->where('department_id', $editing->department_id) as $p)<option value="{{ $p->id }}">{{ $field($p) }}</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Only people in {{ $editing->department?->name ?? 'the same department' }}.</p>
                        @error('primaryId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rl-secondary">Secondary / Dotted-Line Manager <span class="font-normal text-slate-500">(Optional)</span></label>
                        <select id="rl-secondary" wire:model="secondaryId" class="input">
                            <option value="">None</option>
                            @foreach ($people->where('id', '!=', $editing->id) as $p)<option value="{{ $p->id }}">{{ $field($p) }}</option>@endforeach
                        </select>
                        @error('secondaryId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rl-dept-ro">Department</label>
                        <input id="rl-dept-ro" class="input bg-slate-50 text-slate-500" value="{{ $editing->department?->name }}" readonly aria-describedby="rl-dept-hint">
                        <p id="rl-dept-hint" class="sr-only">Change the department on the Role, grade and reporting page.</p>
                    </div>

                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status">
                        <p class="flex items-center gap-1.5 font-semibold"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Backup / Fallback Approver Preview</p>
                        @if ($head)
                            <p class="mt-1">Auto-set to HOD: {{ $head->display_name }} (Head of {{ $editing->department?->name }}) if primary manager is absent or unassigned.</p>
                        @else
                            <p class="mt-1">{{ $editing->department?->name }} has no Department Head yet, so there is no fallback until one is set under Department heads.</p>
                        @endif
                        <details class="mt-2 text-xs">
                            <summary class="cursor-pointer font-medium">Full approval order</summary>
                            <ol class="mt-1 list-decimal space-y-0.5 pl-5">
                                @forelse ($preview as $step)
                                    <li>{{ $step['label'] }}: <span class="font-medium">{{ $step['user']->name }}</span>{{ $step['note'] ? ' ('.$step['note'].')' : '' }}</li>
                                @empty
                                    <li>Nobody yet. Set a line manager or a Department Head.</li>
                                @endforelse
                            </ol>
                        </details>
                    </div>

                    <div>
                        <label class="label" for="rl-date">Effective Date <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="rl-date" type="date" wire:model="effectiveDate" max="{{ today()->toDateString() }}" class="input" required>
                        @error('effectiveDate')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rl-reason">Reason for Change <span class="text-red-600" aria-hidden="true">*</span></label>
                        <textarea id="rl-reason" wire:model="reason" rows="3" class="input" required placeholder="e.g. Promotion / structural alignment"></textarea>
                        @error('reason')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    @if ($history->isNotEmpty())
                        <div>
                            <p class="mb-1 text-sm font-semibold text-slate-800">Recent changes</p>
                            <ul class="space-y-1 text-xs text-slate-600">
                                @foreach ($history as $h)<li>{{ $h->effective_date->format('d M Y') }}: {{ $h->before['primary'] ?? 'none' }} → {{ $h->after['primary'] ?? 'none' }} ({{ $h->reason }})</li>@endforeach
                            </ul>
                        </div>
                    @endif
                </form>
                <x-slot:footer>
                    <button type="submit" form="rl-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Save Reporting Line</button>
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                </x-slot:footer>
            </x-dock-panel>
        @elseif ($mode === 'pick')
            <x-dock-panel title="Assign Reporting Manager" subtitle="Choose who you want to set a manager for." close="close">
                <label class="label" for="rl-pick">Employee</label>
                <select id="rl-pick" wire:model.live="pickId" class="input">
                    <option value="">Choose an employee</option>
                    @foreach ($pickable as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }}){{ $p->reporting_manager_id ? '' : ' - no manager yet' }}</option>@endforeach
                </select>
                <p class="mt-2 text-xs text-slate-500">To give several people the same manager, tick them in the list first and press the button again.</p>
                <x-slot:footer><button type="button" wire:click="close" class="btn">Cancel</button></x-slot:footer>
            </x-dock-panel>
        @elseif ($mode === 'bulk')
            <x-dock-panel title="Assign Reporting Manager" :subtitle="count($selected).' selected'" close="close">
                <form id="rl-bulk" wire:submit="saveBulk" class="space-y-5">
                    <p class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">{{ $selectedPeople->implode(', ') }}</p>
                    <div>
                        <label class="label" for="rlb-manager">Primary Reporting Manager (Line Manager) <span class="text-red-600" aria-hidden="true">*</span></label>
                        <select id="rlb-manager" wire:model="primaryId" class="input" required>
                            <option value="">Choose a manager</option>
                            @foreach ($bulkPeople as $p)<option value="{{ $p->id }}">{{ $field($p) }}</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">People from a different department than the manager are skipped.</p>
                        @error('primaryId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rlb-date">Effective Date <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="rlb-date" type="date" wire:model="effectiveDate" max="{{ today()->toDateString() }}" class="input" required>
                        @error('effectiveDate')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rlb-reason">Reason for Change <span class="text-red-600" aria-hidden="true">*</span></label>
                        <textarea id="rlb-reason" wire:model="reason" rows="3" class="input" required></textarea>
                        @error('reason')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </form>
                <x-slot:footer>
                    <button type="submit" form="rl-bulk" class="btn-primary" wire:loading.attr="disabled" wire:target="saveBulk">Save Reporting Line</button>
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                </x-slot:footer>
            </x-dock-panel>
        @endif
    </div>
</div>
