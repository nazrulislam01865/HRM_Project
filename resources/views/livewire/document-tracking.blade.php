<div>
    <x-page-header :title="'Assignments & Tracking'" subtitle="Monitor the status of assigned documents, follow up with pending signers, and view completed agreements."
                   :crumbs="['Employee Onboarding & Profile', 'HR Document Library', 'Assignments & Tracking']">
        @can('assign.create')
        <a href="{{ route('documents.assign') }}" wire:navigate class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
            Assign New Document
        </a>
        @endcan
        @can('tracking.export')<button type="button" wire:click="export" class="btn">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
            Export CSV Report
        </button>@endcan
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

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            'all' => ['Total Assigned', $counts['all'].' '.Str::plural('Document', $counts['all']), $quarter.' assigned this quarter', 'bg-blue-500'],
            'pending' => ['Pending Signature', $counts['pending'].' Pending', 'Awaiting employee signature', 'bg-amber-500'],
            'completed' => ['Completed & Signed', $counts['completed'].' Signed', 'Stored in employee records', 'bg-green-500'],
            'overdue' => ['Overdue', $counts['overdue'].' Overdue', 'Action required', 'bg-red-500'],
        ] as $key => [$label, $value, $hint, $dot])
            <button type="button" wire:click="setTab('{{ $key }}')" @class(['group flex items-start gap-3 rounded-xl border bg-white px-4 py-3 text-left shadow-sm transition hover:border-[var(--brand)]/50 hover:shadow', 'border-[var(--brand)] ring-1 ring-[var(--brand)]/30' => $tab === $key, 'border-slate-200' => $tab !== $key])>
                <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
                <span class="min-w-0">
                    <span class="block text-xs font-medium text-slate-500">{{ $label }}</span>
                    <span @class(['block text-xl font-bold leading-tight', 'text-red-600' => $key === 'overdue' && $counts['overdue'], 'text-slate-900' => ! ($key === 'overdue' && $counts['overdue'])])>{{ $value }}</span>
                    <span class="block truncate text-xs text-slate-400">{{ $hint }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <section class="card p-0">
        <div class="flex gap-2 overflow-x-auto border-b border-slate-200 px-4 text-sm" role="tablist">
            @foreach (['all' => 'All Assignments', 'pending' => 'Pending', 'responses' => 'Needs HR Response', 'replied' => 'HR Replied', 'completed' => 'Completed', 'overdue' => 'Overdue', 'drafts' => 'Drafts / Waiting / Revoked'] as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')" @class(['tab inline-flex items-center gap-1.5 whitespace-nowrap', 'tab-active' => $tab === $key])>
                    {{ $label }}
                    <span @class(['rounded-full px-1.5 py-px text-[11px] font-semibold', 'bg-[var(--brand)] text-white' => $tab === $key, 'bg-slate-100 text-slate-600' => $tab !== $key, 'bg-red-100 text-red-700' => $tab !== $key && in_array($key, ['overdue', 'responses'], true) && $counts[$key]])>{{ $counts[$key] }}</span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 px-4 py-3">
            <div class="relative min-w-56 flex-1 sm:max-w-sm">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" class="input h-9 py-1.5 pl-9" placeholder="Search employee, document or department…" aria-label="Search assignments">
            </div>
            <div>
                <select id="tr-dept" wire:model.live="department" class="input h-9 w-auto py-1.5" aria-label="Department">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <select id="tr-period" wire:model.live="period" class="input h-9 w-auto py-1.5" aria-label="Assigned date">
                    <option value="all">Assigned: any time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option>
                    <option value="quarter">This quarter</option><option value="year">This year</option>
                </select>
            </div>
            @if ($tab === 'all')
                <div>
                    <select id="tr-status" wire:model.live="status" class="input h-9 w-auto py-1.5" aria-label="Status">
                        <option value="">Any status</option><option value="pending">Pending</option><option value="responses">Needs HR response</option><option value="replied">HR replied</option><option value="completed">Completed</option><option value="overdue">Overdue</option>
                    </select>
                </div>
            @endif
            <div class="ml-auto flex flex-wrap items-center gap-3">
                <button type="button" role="switch" aria-checked="{{ $grouped ? 'true' : 'false' }}" wire:click="$toggle('grouped')" class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                    <span @class(['relative h-5 w-9 rounded-full transition', 'bg-[var(--brand)]' => $grouped, 'bg-slate-300' => ! $grouped])>
                        <span @class(['absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all', 'left-[1.125rem]' => $grouped, 'left-0.5' => ! $grouped])></span>
                    </span>
                    Group by employee
                </button>
                @if ($grouped)
                    <span class="flex items-center gap-1 text-sm">
                        <button type="button" wire:click="expandAll" class="rounded px-1.5 py-0.5 font-medium text-brand hover:bg-blue-50">Expand all</button>
                        <span class="text-slate-300">|</span>
                        <button type="button" wire:click="collapseAll" class="rounded px-1.5 py-0.5 font-medium text-brand hover:bg-blue-50">Collapse all</button>
                    </span>
                @endif
                @if ($tab !== 'drafts' && $tab !== 'completed' && auth()->user()->can('tracking.update'))
                    <button type="button" wire:click="bulkRemind" wire:confirm="Send a reminder for every unsigned document in this view?" class="btn h-9 py-1.5">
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
                    'scheduled' => $doc->waitingFor() === 'login' ? 'Sends when '.$doc->employee?->first_name.' is invited to the portal' : 'Sends automatically when '.$doc->employee?->first_name.' submits their profile',
                    'revoked' => $doc->messages->contains('kind', 'withdrawn') ? 'Withdrawn by HR after the employee responded' : 'Revoked',
                    default => ($doc->requires_signature ? 'Employee: Pending • HR: Ready' : ($doc->viewed_at ? 'Employee: Opened' : 'Employee: Not opened')).($doc->reminded_at ? ' • Reminded '.$doc->reminded_at->format('j M') : ''),
                };
            };
        @endphp

        <div class="tracking-compact px-4 md:max-h-[70vh] md:overflow-auto">
            {{-- Fixed column widths: expanding or collapsing a group must not reflow the table. --}}
            <table class="table-stack w-full rounded-lg border border-slate-200 md:min-w-[1080px] md:table-fixed">
                <colgroup>
                    <col class="w-[30%]"><col class="w-[11%]"><col class="w-[11%]"><col class="w-[14%]"><col class="w-[15%]"><col class="w-[19%]">
                </colgroup>
                <thead class="sticky top-0 z-10 bg-slate-50 shadow-[0_1px_0_rgb(226_232_240)]"><tr>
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
                                <td class="td stack-title">
                                    <div class="flex items-center gap-3">
                                        <button type="button" wire:click="toggle({{ $employee->id }})" class="rounded p-1 text-slate-500 hover:bg-slate-100" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-label="{{ $open ? 'Collapse' : 'Expand' }} {{ $employee->display_name }}">
                                            <svg class="h-4 w-4 transition-transform {{ $open ? '' : '-rotate-90' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                        </button>
                                        <x-avatar :employee="$employee" size="h-8 w-8" />
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-900">{{ $employee->display_name }} <span class="font-normal text-slate-400">· {{ $docs->count() }} {{ Str::plural('doc', $docs->count()) }}</span></p>
                                            <p class="truncate text-xs text-slate-500">{{ collect([$employee->employee_code, $employee->position?->name, $employee->department?->name])->filter()->implode(' • ') }}</p>
                                        </div>
                                    </div>
                                </td>
                                @php $deadline = $employee->deadline(); @endphp
                                <td class="td whitespace-nowrap text-slate-700" data-label="Assigned">{{ $docs->max('assigned_at')?->format('j M Y') ?? '—' }}</td>
                                <td data-label="Deadline" @class(['td whitespace-nowrap', 'font-medium text-red-600' => $waiting && $deadline->isPast()])>{{ $deadline->format('j M Y') }}</td>
                                <td class="td" data-label="Status">
                                    <div class="flex flex-wrap justify-end gap-1.5 md:justify-start">
                                        @foreach (['completed' => ['Completed', 'bg-green-50 text-green-700 ring-green-200'], 'pending' => ['Pending', 'bg-amber-50 text-amber-700 ring-amber-200'], 'overdue' => ['Overdue', 'bg-red-50 text-red-700 ring-red-200'], 'declined' => ['Need Response', 'bg-purple-50 text-purple-700 ring-purple-200'], 'draft' => ['Draft', 'bg-slate-100 text-slate-600 ring-slate-200'], 'scheduled' => ['Waiting', 'bg-sky-50 text-sky-700 ring-sky-200'], 'revoked' => ['Revoked', 'bg-slate-100 text-slate-600 ring-slate-200']] as $state => [$label, $classes])
                                            @if ($summary->get($state))<span class="pill {{ $classes }}">{{ $summary->get($state) }} {{ $label }}</span>@endif
                                        @endforeach
                                        @if ($hrReplied)<span class="pill bg-blue-50 text-blue-700 ring-blue-200" title="HR answered a question or decline">{{ $hrReplied }} HR Replied</span>@endif
                                    </div>
                                </td>
                                @php $sentCount = $docs->whereNotIn('status', ['draft', 'revoked', 'scheduled'])->count(); $signed = $summary->get('completed', 0); @endphp
                                <td class="td text-slate-600" data-label="Signed">
                                    <div class="w-32 max-w-full text-left">
                                    <span class="text-xs">{{ $signed }} of {{ $sentCount }} signed</span>
                                    <span class="mt-1 block h-1.5 w-full max-w-[8rem] overflow-hidden rounded-full bg-slate-100" aria-hidden="true"><span class="block h-full rounded-full bg-green-500" style="width: {{ $sentCount ? round($signed / $sentCount * 100) : 0 }}%"></span></span>
                                    </div>
                                </td>
                                <td class="td stack-actions">
                                    <div class="flex items-center justify-end gap-1">
                                        @if ($waiting)
                                            @can('tracking.update')<button type="button" wire:click="remindEmployee({{ $employee->id }})" class="btn whitespace-nowrap px-2.5 py-1 text-xs" title="Remind about {{ $waiting }} unsigned {{ Str::plural('document', $waiting) }}">Remind{{ $waiting > 1 ? ' all' : '' }}</button>@endcan
                                        @endif
                                        <button type="button" wire:click="toggle({{ $employee->id }})" class="btn whitespace-nowrap px-2.5 py-1 text-xs">{{ $open ? 'Hide' : 'View ('.$docs->count().')' }}</button>
                                        <x-actions-menu :label="'More actions for '.$employee->display_name">
                                            @can('assign.create')<a href="{{ route('documents.assign', ['employee' => $employee->id]) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">Assign another document</a>@endcan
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
                        <tbody><tr><td colspan="6" class="td stack-title py-10 text-center text-slate-500">No assignments here.</td></tr></tbody>
                    @endforelse
                @else
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $doc)
                            @include('livewire.partials.tracking-row', ['doc' => $doc, 'nested' => false, 'progress' => $progress])
                        @empty
                            <tr><td colspan="6" class="td stack-title py-10 text-center text-slate-500">No assignments here.</td></tr>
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
