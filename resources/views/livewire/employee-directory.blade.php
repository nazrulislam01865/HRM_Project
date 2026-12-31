@php
    $tones = ['bg-blue-50 text-blue-700 ring-blue-200', 'bg-violet-50 text-violet-700 ring-violet-200', 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'bg-amber-50 text-amber-700 ring-amber-200', 'bg-rose-50 text-rose-700 ring-rose-200', 'bg-cyan-50 text-cyan-700 ring-cyan-200'];
    $deptTone = fn ($id) => $tones[((int) $id) % count($tones)];
    $statusTone = fn ($s) => match ($s) {
        'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'on_leave' => 'bg-amber-50 text-amber-700 ring-amber-200',
        default => 'bg-slate-100 text-slate-600 ring-slate-200',
    };
@endphp
<div>
    <x-page-header title="Employee Directory" subtitle="Browse, filter, and manage your workforce across all locations" :crumbs="['Onboarding & Profile', 'Employee directory']">
        @can('add_employee.create')
            <a href="{{ route('employees.create') }}" wire:navigate class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                Add Employee
            </a>
        @endcan
        @can('directory.export')
        <button type="button" wire:click="export" class="btn">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
            Export CSV
        </button>
        @endcan
        <div class="flex overflow-hidden rounded-md border border-slate-300" role="group" aria-label="Layout">
            <button type="button" wire:click="setLayout('list')" title="List view" aria-label="List view" aria-pressed="{{ $layout === 'list' ? 'true' : 'false' }}"
                    @class(['flex h-9 w-10 items-center justify-center', 'bg-blue-50 text-[var(--brand)]' => $layout === 'list', 'bg-white text-slate-600 hover:bg-slate-50' => $layout !== 'list'])>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
            </button>
            <button type="button" wire:click="setLayout('grid')" title="Card view" aria-label="Card view" aria-pressed="{{ $layout === 'grid' ? 'true' : 'false' }}"
                    @class(['flex h-9 w-10 items-center justify-center border-l border-slate-300', 'bg-blue-50 text-[var(--brand)]' => $layout === 'grid', 'bg-white text-slate-600 hover:bg-slate-50' => $layout !== 'grid'])>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/></svg>
            </button>
            <button type="button" wire:click="setLayout('org')" title="By department and position" aria-label="By department and position" aria-pressed="{{ $layout === 'org' ? 'true' : 'false' }}"
                    @class(['flex h-9 w-10 items-center justify-center border-l border-slate-300', 'bg-blue-50 text-[var(--brand)]' => $layout === 'org', 'bg-white text-slate-600 hover:bg-slate-50' => $layout !== 'org'])>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="5" rx="1"/><rect x="3" y="16" width="6" height="5" rx="1"/><rect x="15" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M6 16v-2h12v2"/></svg>
            </button>
        </div>
    </x-page-header>

    @if (session('credentials'))
        <div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <p class="font-semibold">Login for the new employee (shown once: email delivery is not set up yet, so pass these on yourself)</p>
            <p>Email: <code>{{ session('credentials')['email'] }}</code> · Temporary password: <code>{{ session('credentials')['password'] }}</code></p>
            <p class="mt-1 text-xs">Sign out, then sign in with these to see the employee's side.</p>
        </div>
    @endif
    @if (session('status'))
        <div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>
    @endif

    {{-- Summary cards --}}
    <div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card flex gap-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0M16 4.5a3.5 3.5 0 010 7M18.5 20a6.5 6.5 0 00-3-5.5"/></svg></span>
            <div><p class="text-sm text-slate-500">Total Employees</p><p class="text-3xl font-bold">{{ $total }}</p><p class="text-xs text-slate-500">+{{ $newThisMonth }} this month</p></div>
        </div>
        <div class="card flex gap-4">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg></span>
            <div><p class="text-sm text-slate-500">Active</p><p class="text-3xl font-bold">{{ $active }}</p><p class="text-xs text-slate-500">{{ $activePercent }}% of workforce</p></div>
        </div>
        <button type="button" wire:click="setChip('on_leave')" title="Show employees on leave" @class(['card flex gap-4 text-left hover:border-[var(--brand)]', 'ring-2 ring-[var(--brand)]' => $chip === 'on_leave'])>
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-rose-50 text-rose-600"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg></span>
            <div><p class="text-sm text-slate-500">On Leave</p><p class="text-3xl font-bold">{{ $onLeave }}</p><p class="text-xs text-slate-500">Current leave status</p></div>
        </button>
        <button type="button" wire:click="setChip('remote')" title="Show remote employees" @class(['card flex gap-4 text-left hover:border-[var(--brand)]', 'ring-2 ring-[var(--brand)]' => $chip === 'remote'])>
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-violet-600"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l9-7 9 7M5.5 9.5V20h13V9.5"/></svg></span>
            <div><p class="text-sm text-slate-500">Remote / WFH</p><p class="text-3xl font-bold">{{ $remote }}</p><p class="text-xs text-slate-500">Remote work arrangement</p></div>
        </button>
    </div>

    {{-- Whose people: everyone, my department, my team --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="inline-flex overflow-hidden rounded-lg border border-slate-300 bg-white text-sm" role="group" aria-label="Show people">
            @foreach (['' => ['Everyone', 'Everyone in the company'], 'department' => ['My department', 'Everyone in your department'], 'team' => ['My team', $leads ? 'The people you lead' : 'Colleagues in the same position as you']] as $value => [$label, $hint])
                <button type="button" wire:click="setCircle('{{ $value }}')" title="{{ $hint }}" aria-pressed="{{ $circle === $value ? 'true' : 'false' }}"
                        @class(['px-3 py-2 sm:px-4', 'border-l border-slate-300' => $value !== '', 'bg-[var(--brand)] font-medium text-white' => $circle === $value, 'text-slate-700 hover:bg-slate-50' => $circle !== $value])>
                    {{ $label }} <span @class(['ml-1 text-xs', 'text-white/80' => $circle === $value, 'text-slate-500' => $circle !== $value])>{{ $circleCounts[$value] }}</span>
                </button>
            @endforeach
        </div>
        <p class="text-xs text-slate-500">
            @if ($circle === 'team'){{ $leads ? 'People you lead: your direct reports and the departments you look after.' : 'Colleagues in the same position and department as you.' }}
            @elseif ($circle === 'department')Everyone in your department{{ $leads ? ' and the departments you look after' : '' }}.
            @else Everyone in the company. Switch to the department view to see it by department and position.@endif
        </p>
    </div>

    {{-- Filters --}}
    <div class="card mb-5">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[2fr_1fr_1fr_1fr_1fr_1fr_auto]">
            <div>
                <label class="label" for="dir-search">Search</label>
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                    <input id="dir-search" wire:model.live.debounce.300ms="search" placeholder="Search by name, employee ID, position or phone" class="input pl-9">
                </div>
            </div>
            <div>
                <label class="label" for="dir-country">Work Country</label>
                <select id="dir-country" wire:model.live="country" class="input">
                    <option value="">All Countries</option>
                    @foreach ($countries as $c) <option>{{ $c }}</option> @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="dir-dept">Department</label>
                <select id="dir-dept" wire:model.live="departmentId" class="input">
                    <option value="">All Departments</option>
                    @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="dir-status">Status</label>
                <select id="dir-status" wire:model.live="status" class="input">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="on_leave">On leave</option>
                    <option value="pre_join">Pre-join</option>
                    @if ($seesArchived)<option value="archived">Archived</option>@endif
                </select>
            </div>
            <div>
                <label class="label" for="dir-office">Location</label>
                <select id="dir-office" wire:model.live="office" class="input">
                    <option value="">All Offices</option>
                    @foreach ($offices as $o) <option>{{ $o }}</option> @endforeach
                </select>
            </div>
            <div>
                <label class="label" for="dir-arrangement">Work arrangement</label>
                <select id="dir-arrangement" wire:model.live="arrangement" class="input">
                    <option value="">All arrangements</option>
                    @foreach ($arrangements as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                </select>
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="clearFilters" class="btn w-full">Clear filters</button>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Quick filters">
                @foreach ($chips as $key => $label)
                    <button type="button" wire:click="setChip('{{ $key }}')" aria-pressed="{{ $chip === $key ? 'true' : 'false' }}"
                            @class(['rounded-full border px-3 py-1 text-sm', 'border-[var(--brand)] bg-blue-50 font-medium text-[var(--brand)]' => $chip === $key, 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => $chip !== $key])>
                        {{ $label }} ({{ $chipCounts[$key] }})
                    </button>
                @endforeach
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16m0 0l-3-3m3 3l3-3M17 20V4m0 0l-3 3m3-3l3 3"/></svg>
                <span class="whitespace-nowrap">Sort by</span>
                <select id="dir-sort" wire:model.live="sort" class="input h-9 w-auto py-1 text-sm">
                    @foreach (\App\Livewire\EmployeeDirectory::SORTS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </label>
        </div>
    </div>

    @if ($layout === 'org')
        {{-- By department, then position --}}
        <div class="space-y-3">
            @forelse ($groups as $department => $positions)
                @php $count = $positions->flatten()->count(); @endphp
                <details class="card group p-0" open wire:key="dept-{{ \Illuminate\Support\Str::slug($department) }}">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 [&::-webkit-details-marker]:hidden">
                        <span class="flex items-center gap-2">
                            <svg class="h-4 w-4 text-slate-400 transition group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            <span class="font-semibold text-slate-900">{{ $department }}</span>
                            <span class="badge bg-slate-100 text-slate-700">{{ $count }} {{ \Illuminate\Support\Str::plural('person', $count) }}</span>
                        </span>
                        <span class="text-xs text-slate-500">{{ $positions->count() }} {{ \Illuminate\Support\Str::plural('position', $positions->count()) }}</span>
                    </summary>
                    <div class="space-y-4 border-t border-slate-100 px-4 py-4">
                        @foreach ($positions as $position => $people)
                            <section aria-label="{{ $position }} in {{ $department }}">
                                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $position }} <span class="font-normal">({{ $people->count() }})</span></h3>
                                <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                    @foreach ($people as $employee)
                                        <li class="flex items-center gap-3 rounded-lg border border-slate-200 p-2.5" wire:key="org-{{ $employee->id }}">
                                            <x-avatar :employee="$employee" size="h-9 w-9" />
                                            <div class="min-w-0">
                                                @can('view', $employee)
                                                    <a href="{{ route('employees.show', $employee) }}" wire:navigate class="block truncate text-sm font-medium text-[var(--brand)] hover:underline">{{ $employee->display_name }}</a>
                                                @else
                                                    <p class="truncate text-sm font-medium text-slate-900">{{ $employee->display_name }}</p>
                                                @endcan
                                                <p class="truncate text-xs text-slate-500">{{ $employee->work_email }}</p>
                                                @if (($heads[$department] ?? null) === $employee->id)<span class="badge mt-0.5 bg-violet-100 text-violet-800">Head of department</span>@endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                </details>
            @empty
                <div class="card text-center text-slate-500">No employees found.</div>
            @endforelse
        </div>
    @elseif ($layout === 'grid')
        {{-- Card view --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
            @forelse ($employees as $employee)
                <div class="card flex flex-col gap-2" wire:key="card-{{ $employee->id }}">
                    <div class="flex items-center gap-3">
                        <x-avatar :employee="$employee" size="h-10 w-10" />
                        <div class="min-w-0">
                            @can('view', $employee)
                                @can('view', $employee)<a href="{{ route('employees.show', $employee) }}" wire:navigate class="block truncate font-semibold text-[var(--brand)] hover:underline">{{ $employee->display_name }}</a>@else<span class="block truncate font-semibold text-slate-900">{{ $employee->display_name }}</span>@endcan
                            @else
                                <p class="truncate font-semibold">{{ $employee->display_name }}</p>
                            @endcan
                            <p class="text-xs text-slate-500">Joined {{ $employee->join_date?->format('M Y') }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 text-sm"><span class="font-medium">{{ $employee->employee_code }}</span><x-copy-button :text="$employee->employee_code" label="employee ID" /></div>
                    <p class="text-sm">{{ $employee->position?->name }} · {{ $employee->department?->name }}</p>
                    <div class="flex items-center gap-1 text-sm text-slate-600"><span>{{ $employee->work_phone ?: '—' }}</span>@if ($employee->work_phone)<x-copy-button :text="$employee->work_phone" label="contact number" />@endif</div>
                    <p class="truncate text-sm text-slate-600">{{ $employee->work_email }}</p>
                    <div>@if ($employee->archived_at)<span class="badge bg-slate-100 text-slate-600 ring-1 ring-slate-200">Archived</span>@else<span class="badge ring-1 {{ $statusTone($employee->status) }}">{{ \App\Livewire\EmployeeDirectory::statusLabel($employee->status) }}</span>@endif</div>
                    @can('view', $employee)
                        @can('view', $employee)<div class="mt-auto pt-2"><a href="{{ route('employees.show', $employee) }}" wire:navigate class="btn">View Profile</a></div>@endcan
                    @endcan
                </div>
            @empty
                <div class="card text-center text-slate-500 sm:col-span-2 lg:col-span-3 2xl:col-span-4">No employees found.</div>
            @endforelse
        </div>
    @else
        {{-- List view. It scrolls sideways on narrow screens. --}}
        <div class="card overflow-hidden p-0">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Employee directory results">
                <table class="w-full min-w-[68rem] text-sm">
                    <thead class="bg-slate-50 text-left">
                        <tr>
                            <th class="th">Employee</th><th class="th">Employee ID</th><th class="th">Position</th><th class="th">Department</th>
                            <th class="th">Contact Number</th><th class="th">Contact Email</th><th class="th">Status</th><th class="th text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($employees as $employee)
                            <tr wire:key="emp-{{ $employee->id }}" class="hover:bg-slate-50/60">
                                <td class="td whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <x-avatar :employee="$employee" />
                                        <div class="min-w-0">
                                            @can('view', $employee)
                                                @can('view', $employee)<a href="{{ route('employees.show', $employee) }}" wire:navigate class="font-semibold text-slate-900 hover:text-[var(--brand)] hover:underline">{{ $employee->display_name }}</a>@else<span class="font-semibold text-slate-900">{{ $employee->display_name }}</span>@endcan
                                            @else
                                                <span class="font-semibold">{{ $employee->display_name }}</span>
                                            @endcan
                                            @if ($employee->created_at?->gt(now()->subDays(3)))<span class="ml-1 rounded-full bg-emerald-50 px-1.5 py-px text-[10px] font-semibold uppercase text-emerald-700 ring-1 ring-emerald-200" title="Added {{ $employee->created_at->diffForHumans() }}">New</span>@endif
                                            <p class="text-xs text-slate-500">Joined {{ $employee->join_date?->format('M Y') }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="td whitespace-nowrap"><div class="flex items-center gap-1"><span>{{ $employee->employee_code }}</span><x-copy-button :text="$employee->employee_code" label="employee ID" /></div></td>
                                <td class="td whitespace-nowrap">{{ $employee->position?->name ?: '—' }}</td>
                                <td class="td whitespace-nowrap">
                                    @if ($employee->department)<span class="badge ring-1 {{ $deptTone($employee->department_id) }}">{{ $employee->department->name }}</span>@else <span class="text-slate-400">—</span>@endif
                                </td>
                                <td class="td whitespace-nowrap">
                                    @if ($employee->work_phone)
                                        <div class="flex items-center gap-1"><span>{{ $employee->work_phone }}</span><x-copy-button :text="$employee->work_phone" label="contact number" /></div>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="td whitespace-nowrap">{{ $employee->work_email }}</td>
                                <td class="td">@if ($employee->archived_at)<span class="badge bg-slate-100 text-slate-600 ring-1 ring-slate-200">Archived</span>@else<span class="badge ring-1 {{ $statusTone($employee->status) }}">{{ \App\Livewire\EmployeeDirectory::statusLabel($employee->status) }}</span>@endif</td>
                                <td class="td">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('view', $employee)
                                            @can('view', $employee)<a href="{{ route('employees.show', $employee) }}" wire:navigate class="btn whitespace-nowrap px-2.5 py-1 text-xs">View Profile</a>@endcan
                                        @endcan
                                        {{-- The menu floats over the page: inside the scrolling table it would be cut off on short lists. --}}
                                        <div class="relative" x-data="{ open: false, top: 0, left: 0, show() {
                                                 this.open = true;
                                                 this.$nextTick(() => {
                                                     const b = this.$refs.actionsBtn.getBoundingClientRect(), m = this.$refs.actionsMenu;
                                                     this.left = Math.max(8, b.right - m.offsetWidth);
                                                     this.top = b.bottom + 4 + m.offsetHeight > window.innerHeight ? Math.max(8, b.top - 4 - m.offsetHeight) : b.bottom + 4;
                                                 });
                                             } }"
                                             x-on:scroll.window.capture="open = false" x-on:resize.window="open = false"
                                             x-on:click.outside="open = false"
                                             x-on:keydown.escape="open = false; $refs.actionsBtn.focus()">
                                            <button type="button" x-ref="actionsBtn" x-on:click="open ? open = false : show()"
                                                    x-on:keydown.down.prevent="show(); $nextTick(() => $refs.actionsMenu.querySelector('[role=menuitem]')?.focus())"
                                                    x-on:keydown.up.prevent="show(); $nextTick(() => { let i = $refs.actionsMenu.querySelectorAll('[role=menuitem]'); i[i.length - 1]?.focus() })"
                                                    class="btn px-2 py-1" aria-haspopup="menu" :aria-expanded="open" aria-label="Actions for {{ $employee->display_name }}">
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
                                            </button>
                                            <div x-show="open" x-cloak x-transition x-ref="actionsMenu" role="menu" x-bind:style="{ top: top + 'px', left: left + 'px' }"
                                                 x-on:keydown.down.prevent="($event.target.closest('[role=menuitem]') ?? $event.target).nextElementSibling?.focus()"
                                                 x-on:keydown.up.prevent="($event.target.closest('[role=menuitem]') ?? $event.target).previousElementSibling?.focus()"
                                                 class="fixed z-20 w-44 rounded-lg border border-slate-200 bg-white py-1 text-left shadow-lg">
                                                @can('update', $employee)
                                                    <a href="{{ route('employees.edit', $employee) }}" wire:navigate tabindex="-1" class="block px-3 py-2 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Edit employee</a>
                                                @endcan
                                                @if (auth()->user()->can('work_details.update') && \App\Support\Access::reaches(auth()->user(), $employee, 'work_details', 'work_details.update'))
                                                    <a href="{{ route('employees.work', $employee) }}" wire:navigate tabindex="-1" class="block px-3 py-2 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Edit work details</a>
                                                @endif
                                                @can('role_assignments.view')
                                                    <a href="{{ route('role-assignments', ['employee' => $employee->id]) }}" wire:navigate tabindex="-1" class="block px-3 py-2 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Role &amp; reporting</a>
                                                @endcan
                                                @can('onboarding.view')
                                                    <a href="{{ route('onboarding') }}" wire:navigate tabindex="-1" class="block px-3 py-2 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Open onboarding</a>
                                                @endcan
                                                <button type="button" tabindex="-1" x-on:click="copyText(@js($employee->work_email)); open = false" class="block w-full px-3 py-2 text-left hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Copy email</button>
                                                @if ($employee->archived_at)
                                                    @can('archive', $employee)
                                                        <button type="button" tabindex="-1" wire:click="restoreEmployee({{ $employee->id }})" x-on:click="open = false" class="block w-full px-3 py-2 text-left hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Restore</button>
                                                    @endcan
                                                @else
                                                    @can('archive', $employee)
                                                        <button type="button" tabindex="-1" wire:click="askArchive({{ $employee->id }})" x-on:click="open = false" class="block w-full px-3 py-2 text-left hover:bg-slate-50 focus:bg-slate-50 focus:outline-none" role="menuitem">Archive</button>
                                                    @endcan
                                                @endif
                                                @can('delete', $employee)
                                                    <button type="button" tabindex="-1" wire:click="askDelete({{ $employee->id }})" x-on:click="open = false" class="block w-full px-3 py-2 text-left text-red-700 hover:bg-red-50 focus:bg-red-50 focus:outline-none" role="menuitem">Delete</button>
                                                @endcan
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="td text-center text-slate-500">No employees found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="flex items-center gap-1 border-t border-slate-100 px-4 py-2 text-xs text-slate-500 lg:hidden scroll-hint">
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 7l-5 5 5 5M16 7l5 5-5 5M3 12h18"/></svg>
                Scroll horizontally
            </p>
        </div>
    @endif

    {{-- Pagination --}}
    <div @class(['mt-4 flex flex-wrap items-center justify-between gap-3 text-sm', 'hidden' => $layout === 'org'])>
        <span class="text-slate-600">Showing {{ $employees->firstItem() ?? 0 }}–{{ $employees->lastItem() ?? 0 }} of {{ $employees->total() }} employees</span>
        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-2 text-slate-600">Rows per page
                <select wire:model.live="perPage" class="input w-20"><option value="10">10</option><option value="20">20</option><option value="50">50</option></select>
            </label>
            <nav class="flex items-center gap-1" aria-label="Pages">
                <button type="button" wire:click="previousPage" @disabled($employees->onFirstPage()) class="btn disabled:opacity-50">Previous</button>
                @php
                    $last = max(1, $employees->lastPage());
                    $current = $employees->currentPage();
                    // First, last and two pages either side of the current one.
                    $pages = array_values(array_filter(range(1, $last), fn ($p) => $p === 1 || $p === $last || abs($p - $current) <= 2));
                @endphp
                @foreach ($pages as $i => $page)
                    @if ($i > 0 && $page - $pages[$i - 1] > 1)<span class="px-1 text-slate-400">…</span>@endif
                    <button type="button" wire:click="gotoPage({{ $page }})" aria-current="{{ $page === $employees->currentPage() ? 'page' : 'false' }}"
                            @class(['btn min-w-9', 'border-[var(--brand)] bg-blue-50 text-[var(--brand)]' => $page === $employees->currentPage()])>{{ $page }}</button>
                @endforeach
                <button type="button" wire:click="nextPage" @disabled(! $employees->hasMorePages()) class="btn disabled:opacity-50">Next</button>
            </nav>
        </div>
    </div>

    @include('livewire.partials.employee-removal')
</div>
