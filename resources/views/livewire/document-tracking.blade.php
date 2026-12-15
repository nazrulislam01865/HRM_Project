<div>
    <x-page-header :title="'Assignments & Tracking'" subtitle="Monitor the status of assigned documents, follow up with pending signers, and view completed agreements."
                   :crumbs="['Employee Onboarding & Profile', 'HR Document Library', 'Assignments & Tracking']">
        <a href="{{ route('documents.assign') }}" wire:navigate class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
            Assign New Document
        </a>
        <button type="button" wire:click="export" class="btn">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
            Export CSV Report
        </button>
        <x-back-button :back="$back" />
    </x-page-header>

    @if ($focus)
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm text-blue-800">
            Showing documents for <strong>{{ $focus->display_name }}</strong> ({{ $focus->employee_code }}) only.
            <button type="button" wire:click="clearEmployee" class="ml-auto font-medium text-[var(--brand)] hover:underline">Show everyone</button>
        </div>
    @endif

    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat"><p class="stat-label">Total Assigned</p><p class="stat-value">{{ $counts['all'] }} {{ Str::plural('Document', $counts['all']) }}</p><p class="stat-hint">{{ $quarter }} assigned this quarter</p></div>
        <div class="stat"><p class="stat-label">Pending Signature</p><p class="stat-value">{{ $counts['pending'] }} Pending</p><p class="stat-hint">Awaiting employee signature</p></div>
        <div class="stat"><p class="stat-label">Completed &amp; Signed</p><p class="stat-value">{{ $counts['completed'] }} Signed</p><p class="stat-hint">Stored in employee records</p></div>
        <div class="stat"><p class="stat-label">Overdue</p><p class="stat-value {{ $counts['overdue'] ? 'text-red-600' : '' }}">{{ $counts['overdue'] }} Overdue</p><p class="stat-hint">Action required</p></div>
    </div>

    <section class="card p-0">
        <div class="flex gap-2 overflow-x-auto border-b border-slate-200 px-4 text-sm" role="tablist">
            @foreach (['all' => 'All Assignments', 'pending' => 'Pending', 'responses' => 'Needs HR Response', 'replied' => 'HR Replied', 'completed' => 'Completed', 'overdue' => 'Overdue', 'drafts' => 'Drafts / Revoked'] as $key => $label)
                <button type="button" role="tab" wire:click="setTab('{{ $key }}')" @class(['tab whitespace-nowrap', 'tab-active' => $tab === $key])>{{ $label }} ({{ $counts[$key] }})</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-end gap-3 px-4 py-4">
            <div class="relative min-w-60 flex-1 sm:max-w-md">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Search by employee, document, or department..." aria-label="Search assignments">
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-500" for="tr-dept">Department</label>
                <select id="tr-dept" wire:model.live="department" class="input w-auto">
                    <option value="">All</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs text-slate-500" for="tr-period">Assigned Date</label>
                <select id="tr-period" wire:model.live="period" class="input w-auto">
                    <option value="all">All time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option>
                    <option value="quarter">This quarter</option><option value="year">This year</option>
                </select>
            </div>
            @if ($tab === 'all')
                <div>
                    <label class="mb-1 block text-xs text-slate-500" for="tr-status">Status</label>
                    <select id="tr-status" wire:model.live="status" class="input w-auto">
                        <option value="">All</option><option value="pending">Pending</option><option value="responses">Needs HR response</option><option value="replied">HR replied</option><option value="completed">Completed</option><option value="overdue">Overdue</option>
                    </select>
                </div>
            @endif
            <div class="ml-auto flex flex-wrap items-center gap-3">
                <button type="button" wire:click="$toggle('grouped')" @class(['inline-flex items-center gap-1.5 rounded-md px-3 py-2 text-sm font-medium', 'bg-brand text-white' => $grouped, 'border border-slate-300 bg-white text-slate-700' => ! $grouped])>
                    @if ($grouped)<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>@endif
                    Group by Employee
                </button>
                @if ($grouped)
                    <button type="button" wire:click="expandAll" class="text-sm font-medium text-brand hover:underline">Expand All</button>
                    <button type="button" wire:click="collapseAll" class="text-sm font-medium text-brand hover:underline">Collapse All</button>
                @endif
                @if ($tab !== 'drafts' && $tab !== 'completed')
                    <button type="button" wire:click="bulkRemind" wire:confirm="Send a reminder for every unsigned document in this view?" class="btn">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                        Send Bulk Reminders
                    </button>
                @endif
            </div>
        </div>

        @php
            $progress = function ($doc) {
                return match ($doc->state()) {
                    'completed' => 'Signed '.$doc->accepted_at->format('j M Y'),
                    'overdue' => $doc->requires_signature ? 'Awaiting signature' : 'Awaiting acknowledgment',
                    'declined' => ($doc->response_type === 'decline' ? 'Employee declined: “' : 'Employee asked: “').\Illuminate\Support\Str::limit((string) $doc->employee_comment, 60).'”',
                    'draft' => 'Not sent yet',
                    'revoked' => $doc->messages->contains('kind', 'withdrawn') ? 'Withdrawn by HR after the employee responded' : 'Revoked',
                    default => ($doc->requires_signature ? 'Employee: Pending • HR: Ready' : ($doc->viewed_at ? 'Employee: Opened' : 'Employee: Not opened')).($doc->reminded_at ? ' • Reminded '.$doc->reminded_at->format('j M') : ''),
                };
            };
        @endphp

        <div class="overflow-x-auto px-4">
            {{-- Fixed column widths: expanding or collapsing a group must not reflow the table. --}}
            <table class="w-full min-w-[1080px] table-fixed rounded-lg border border-slate-200">
                <colgroup>
                    <col class="w-[30%]"><col class="w-[11%]"><col class="w-[11%]"><col class="w-[14%]"><col class="w-[15%]"><col class="w-[19%]">
                </colgroup>
                <thead class="bg-slate-50"><tr>
                    <th class="th">Employee / Document</th><th class="th whitespace-nowrap">Assigned On</th><th class="th whitespace-nowrap" title="Profile completion deadline set when the employee was added">Deadline</th>
                    <th class="th">Status</th><th class="th">Signatories Progress</th><th class="th text-right">Actions</th>
                </tr></thead>

                @if ($grouped)
                    @forelse ($groups as $employee)
                        @php
                            $docs = $employee->trackedDocuments;
                            $open = $allExpanded || in_array($employee->id, $expanded, true);
                            $summary = $docs->groupBy(fn ($d) => $d->state())->map->count();
                            $waiting = $docs->filter(fn ($d) => in_array($d->state(), ['pending', 'overdue'], true))->count();
                            $hrReplied = $docs->filter(fn ($d) => $d->state() !== 'declined' && $d->messages->contains('author', 'hr'))->count();
                        @endphp
                        <tbody wire:key="grp-{{ $employee->id }}" class="border-t border-slate-200">
                            <tr @class(['bg-blue-50/40' => $open])>
                                <td class="td">
                                    <div class="flex items-center gap-3">
                                        <button type="button" wire:click="toggle({{ $employee->id }})" class="rounded p-1 text-slate-500 hover:bg-slate-100" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-label="{{ $open ? 'Collapse' : 'Expand' }} {{ $employee->display_name }}">
                                            <svg class="h-4 w-4 transition-transform {{ $open ? '' : '-rotate-90' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                        </button>
                                        <x-avatar :employee="$employee" size="h-10 w-10" />
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900">{{ $employee->display_name }}</p>
                                            <p class="truncate text-xs text-slate-500">{{ collect([$employee->employee_code, $employee->position?->name, $employee->department?->name])->filter()->implode(' • ') }}</p>
                                            <p class="text-xs text-slate-400">{{ $docs->count() }} {{ Str::plural('document', $docs->count()) }} assigned</p>
                                        </div>
                                    </div>
                                </td>
                                @php $deadline = $employee->deadline(); @endphp
                                <td class="td whitespace-nowrap text-slate-700">{{ $docs->max('assigned_at')?->format('j M Y') ?? '—' }}</td>
                                <td @class(['td whitespace-nowrap', 'font-medium text-red-600' => $waiting && $deadline->isPast()])>{{ $deadline->format('j M Y') }}</td>
                                <td class="td">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach (['completed' => ['Completed', 'bg-green-50 text-green-700 ring-green-200'], 'pending' => ['Pending', 'bg-amber-50 text-amber-700 ring-amber-200'], 'overdue' => ['Overdue', 'bg-red-50 text-red-700 ring-red-200'], 'declined' => ['Need Response', 'bg-purple-50 text-purple-700 ring-purple-200'], 'draft' => ['Draft', 'bg-slate-100 text-slate-600 ring-slate-200'], 'revoked' => ['Revoked', 'bg-slate-100 text-slate-600 ring-slate-200']] as $state => [$label, $classes])
                                            @if ($summary->get($state))<span class="pill {{ $classes }}">{{ $summary->get($state) }} {{ $label }}</span>@endif
                                        @endforeach
                                        @if ($hrReplied)<span class="pill bg-blue-50 text-blue-700 ring-blue-200" title="HR answered a question or decline">{{ $hrReplied }} HR Replied</span>@endif
                                    </div>
                                </td>
                                <td class="td whitespace-nowrap text-slate-600">{{ $summary->get('completed', 0) }} of {{ $docs->whereNotIn('status', ['draft', 'revoked'])->count() }} signed</td>
                                <td class="td">
                                    <div class="flex items-center justify-end gap-1">
                                        @if ($waiting)
                                            <button type="button" wire:click="remindEmployee({{ $employee->id }})" class="btn whitespace-nowrap px-2.5 py-1 text-xs">Send Reminder{{ $waiting > 1 ? ' All' : '' }}</button>
                                        @endif
                                        <button type="button" wire:click="toggle({{ $employee->id }})" class="btn whitespace-nowrap px-2.5 py-1 text-xs">{{ $open ? 'Collapse' : ($docs->count() > 1 ? 'View All ('.$docs->count().')' : 'View Document') }}</button>
                                        <x-actions-menu :label="'More actions for '.$employee->display_name">
                                            <a href="{{ route('documents.assign', ['employee' => $employee->id]) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">Assign another document</a>
                                            <a href="{{ route('employees.show', ['employee' => $employee->id, 'tab' => 'hrdocs', 'from' => 'tracking']) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">Open HR documents</a>
                                        </x-actions-menu>
                                    </div>
                                </td>
                            </tr>
                            @if ($open)
                                @foreach ($docs as $doc)
                                    @include('livewire.partials.tracking-row', ['doc' => $doc, 'nested' => true, 'progress' => $progress])
                                @endforeach
                            @endif
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="6" class="td py-10 text-center text-slate-500">No assignments here.</td></tr></tbody>
                    @endforelse
                @else
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $doc)
                            @include('livewire.partials.tracking-row', ['doc' => $doc, 'nested' => false, 'progress' => $progress])
                        @empty
                            <tr><td colspan="6" class="td py-10 text-center text-slate-500">No assignments here.</td></tr>
                        @endforelse
                    </tbody>
                @endif
            </table>
        </div>

        @php $page = $grouped ? $groups : $rows; @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 text-sm text-slate-600">
            <p>
                Showing {{ $page->firstItem() ?? 0 }}–{{ $page->lastItem() ?? 0 }} of {{ $page->total() }}
                {{ $grouped ? Str::plural('employee', $page->total()).' ('.$filteredCount.' '.Str::plural('assignment', $filteredCount).')' : Str::plural('assignment', $page->total()) }}
            </p>
            <div>{{ $page->links() }}</div>
        </div>
    </section>
</div>
