<div>
    @php $tones = ['assigned' => 'bg-emerald-100 text-emerald-800', 'unassigned' => 'bg-amber-100 text-amber-800', 'inactive' => 'bg-slate-200 text-slate-700', 'protected' => 'bg-violet-100 text-violet-800']; @endphp
    <x-page-header title="Employee Access" subtitle="Assign roles to existing employees. New employee profiles are created only in Employee Onboarding." :crumbs="['Access and approval', 'Employee Access']">
        @can('add_employee.create')<a href="{{ route('employees.create') }}" wire:navigate class="btn">Go to Onboarding</a>@endcan
    </x-page-header>
    @include('livewire.leave.flash')
    @error('process')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

    <ol class="card mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-3 text-sm text-slate-700">
        @foreach (['Employee created in Onboarding', 'Search employee here', 'Assign role', 'Access enabled'] as $step)
            <li class="flex items-center gap-2"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-[var(--brand)] text-[11px] font-bold text-white">{{ $loop->iteration }}</span> <span>{{ $step }}</span>@unless ($loop->last)<span class="text-slate-400" aria-hidden="true">›</span>@endunless</li>
        @endforeach
    </ol>
    @if ($waiting)<p class="mb-4 text-sm text-slate-600"><span>{{ $waiting }} employee(s) have no login yet.</span> <span>Invite them from their profile first.</span></p>@endif

    <div class="grid items-start gap-5 {{ $chosen ? 'xl:grid-cols-[minmax(0,1fr)_28rem]' : '' }}">
        <section class="card overflow-hidden p-0">
            <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-3">
                <div><label class="label" for="ea-s">Search employee</label><input id="ea-s" type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="Name, email or employee ID"></div>
                <div><label class="label" for="ea-st">Access status</label><select id="ea-st" wire:model.live="status" class="input"><option value="">All</option>@foreach (\App\Livewire\EmployeeAccess::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div><label class="label" for="ea-d">Department</label><select id="ea-d" wire:model.live="departmentId" class="input"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
            </div>
            <div class="overflow-x-auto">
                <table class="table-stack w-full text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Department</th><th class="th">Assigned roles</th><th class="th">Access status</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $r)
                            <tr wire:key="ea-{{ $r->user->id }}" @class(['bg-blue-50/60' => $chosen?->user->id === $r->user->id])>
                                <td class="td stack-title"><span class="font-medium text-slate-900">{{ $r->user->name }}</span><span class="block text-xs text-slate-500">{{ $r->employee?->employee_code ?? 'No employee record' }} · {{ $r->user->email }}</span></td>
                                <td class="td" data-label="Department">{{ $r->employee?->department?->name ?? '—' }}<span class="block text-xs text-slate-500">{{ $r->employee?->position?->name }}</span></td>
                                <td class="td" data-label="Assigned roles"><div class="flex flex-wrap gap-1">@forelse ($r->roles as $held)<span class="badge bg-slate-100 text-slate-800">{{ $held->role->name }}</span>@empty<span class="text-slate-500">No role</span>@endforelse</div></td>
                                <td class="td" data-label="Access status"><span class="badge {{ $tones[$r->status] }}">{{ \App\Livewire\EmployeeAccess::STATUSES[$r->status] }}</span></td>
                                <td class="td stack-actions text-right"><button type="button" class="btn" wire:click="choose({{ $r->user->id }})">Manage access</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="td py-8 text-center text-slate-500">No employee matches these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if ($chosen)
            @php $u = $chosen->user; $e = $chosen->employee; @endphp
            <aside class="card space-y-5 xl:sticky xl:top-20" wire:key="chosen-{{ $u->id }}" x-init="window.innerWidth < 1280 && $el.scrollIntoView({behavior: 'smooth'})">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 class="text-lg font-semibold text-slate-900">{{ $u->name }}</h2><p class="text-sm text-slate-500">{{ $e ? $e->employee_code.' · '.$e->department?->name : $u->email }}</p></div>
                    <button type="button" class="btn" wire:click="closePanel">Close</button>
                </div>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-slate-500">Login status</dt><dd class="font-semibold">{{ $u->is_active ? 'Active' : ($e?->status === 'active' && $chosen->roles->isEmpty() ? 'Not activated' : 'Disabled') }}</dd></div>
                    <div><dt class="text-slate-500">Employment status</dt><dd class="font-semibold">{{ $e ? ucfirst(str_replace('_', ' ', $e->status)) : 'No employee record' }}</dd></div>
                </dl>
                @if ($chosen->status === 'protected')
                    <p class="rounded-md bg-violet-50 px-3 py-2 text-sm text-violet-900">This login is protected by the system. It always has full access and cannot be changed, limited or removed here.</p>
                @elseif (! $canChange)
                    <p class="rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700">Only the Super Administrator can change access.</p>
                @else
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn" wire:click="changeLogin({{ $u->is_active ? 'false' : 'true' }})" wire:confirm="{{ $u->is_active ? 'Suspend this login? The person is signed out at once.' : 'Let this person sign in?' }}" wire:loading.attr="disabled">{{ $u->is_active ? 'Suspend login' : 'Activate login' }}</button>
                        @if ($e)<button type="button" class="btn" wire:click="openLifecycle">Employee lifecycle</button>@endif
                    </div>
                    <form wire:submit="assign" class="space-y-3 border-t border-slate-200 pt-4">
                        <div><label class="label" for="ar">Role to assign</label><select id="ar" wire:model="roleId" class="input"><option value="">Choose…</option>@foreach ($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select>@error('roleId')<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label" for="ax">Expiry (optional)</label><input id="ax" type="date" min="{{ today()->toDateString() }}" wire:model="endsOn" class="input">@error('endsOn')<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label" for="as">Assignment scope (optional restriction)</label>
                            <select id="as" wire:model.live="scope" class="input"><option value="">Use the role’s permission scopes</option>@foreach ($scopes as $k => $l)@if ($k !== 'all')<option value="{{ $k }}">{{ $l }}</option>@endif @endforeach</select>
                            <p class="mt-1 text-xs text-slate-500">Limits this role further; never grants extra access.</p>
                            @include('livewire.partials.scope-picker', ['model' => 'custom'])
                            @error('scope')<p class="error">{{ $message }}</p>@enderror</div>
                        <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">Assign role</button>
                    </form>
                @endif

                <section><h3 class="mb-2 font-semibold text-slate-900">Assigned roles</h3>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @forelse ($chosen->roles as $held)
                            <li class="flex items-start justify-between gap-3 py-2" wire:key="held-{{ $held->id }}">
                                <span><span class="font-medium text-slate-900">{{ $held->role->name }}</span>@unless ($held->role->is_active) <span class="badge bg-slate-200 text-slate-700">Inactive role</span>@endunless
                                    <span class="block text-xs text-slate-500">{{ $held->role->description }}</span>
                                    <span class="block text-xs text-slate-500">{{ $held->ends_on ? 'Expires '.$held->ends_on->format('d M Y') : 'No expiry' }}</span></span>
                                @if ($canChange)<button type="button" class="shrink-0 text-sm font-medium text-red-700 hover:underline" wire:click="revoke('{{ $held->id }}')" wire:confirm="Remove this role? The access ends at once.">Remove</button>@endif
                            </li>
                        @empty
                            <li class="py-2 text-slate-500">No role assigned. This person cannot open anything yet.</li>
                        @endforelse
                    </ul></section>
                @php $limited = $chosen->roles->filter(fn ($h) => $h->scope); @endphp
                @if ($limited->isNotEmpty())
                    <section><h3 class="mb-2 font-semibold text-slate-900">Assignment restrictions</h3>
                        <ul class="space-y-1 text-sm">@foreach ($limited as $h)<li class="flex justify-between gap-3"><span>{{ $h->role->name }}</span><span class="text-right text-slate-600"><span>{{ $scopes[$h->scope] }}</span>
                            @foreach ($h->custom as $kind => $ids)<span class="block text-xs">{{ collect($ids)->map(fn ($id) => $lists[$kind][$id] ?? null)->filter()->implode(', ') }}</span>@endforeach</span></li>@endforeach</ul></section>
                @endif
                @can('roles.view')<a href="{{ route('access-preview', ['user' => $u->id]) }}" wire:navigate class="btn w-full">Preview access</a>@endcan
            </aside>
        @endif
    </div>

    @if ($lifecycle && $chosen?->employee)
        <x-side-panel title="Employee lifecycle" :subtitle="$chosen->user->name" close="closeLifecycle" wide>
            <form id="lifecycle-form" wire:submit="saveLifecycle" class="space-y-4 text-sm">
                <div><label class="label" for="lt">Change</label><select id="lt" wire:model.live="lifecycleType" class="input">@foreach (\App\Models\EmployeeAssignment::LIFECYCLE as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>@error('lifecycleType')<p class="error">{{ $message }}</p>@enderror</div>
                @if ($lifecycleType === 'transfer')
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="ld">New department</label><select id="ld" wire:model.live="toDepartment" class="input">@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error('toDepartment')<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label class="label" for="lo">New branch</label><input id="lo" list="offices" wire:model="toOffice" class="input"><datalist id="offices">@foreach ($lists['offices'] as $o)<option value="{{ $o }}"></option>@endforeach</datalist>@error('toOffice')<p class="error">{{ $message }}</p>@enderror</div>
                    </div>
                @endif
                @if (in_array($lifecycleType, ['transfer', 'promotion']))
                    <div><label class="label" for="lp">{{ $lifecycleType === 'transfer' ? 'Designation in the new department' : 'New designation' }}</label><select id="lp" wire:model="toPosition" class="input"><option value="">Choose…</option>@foreach ($positions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error('toPosition')<p class="error">{{ $message }}</p>@enderror</div>
                @elseif ($lifecycleType === 'manager')
                    <div><label class="label" for="lm">New reporting manager</label><select id="lm" wire:model="managerId" class="input"><option value="">No manager</option>@foreach ($managers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error('managerId')<p class="error">{{ $message }}</p>@enderror</div>
                @elseif ($lifecycleType === 'termination')
                    <p class="rounded-md bg-red-50 px-3 py-2 text-red-800">Employment becomes Terminated and the login is disabled. The record and its history are kept.</p>
                @else
                    <p class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">Employment becomes Active again. The old roles are cleared and the login stays off until you assign a role and activate it.</p>
                @endif
                <div><label class="label" for="le">Effective date</label><input id="le" type="date" wire:model="effectiveOn" class="input"><p class="mt-1 text-xs text-slate-500">A later date plans the change for that day.</p>@error('effectiveOn')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="lr">Reason</label><textarea id="lr" rows="3" wire:model="reason" class="input"></textarea>@error('reason')<p class="error">{{ $message }}</p>@enderror</div>
                <p class="text-xs text-slate-500">Requests already sent keep their approval route.</p>
            </form>
            <h3 class="mb-2 mt-6 font-semibold text-slate-900">History</h3>
            <ul class="divide-y divide-slate-100 text-sm">
                @forelse ($history as $h)
                    <li class="py-2"><p class="flex justify-between gap-3 font-medium text-slate-900"><span>{{ (\App\Models\EmployeeAssignment::LIFECYCLE + \App\Models\EmployeeAssignment::ACTIONS)[$h->action_type] ?? $h->action_type }}</span><span class="badge {{ $h->status === 'applied' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ ucfirst($h->status) }}</span></p>
                        <p class="text-xs text-slate-500">{{ $h->effective_date->format('d M Y') }} · {{ $h->author?->name }}</p>
                        <p class="text-slate-600">{{ $h->remarks }}</p>
                        @foreach ($h->after ?? [] as $what => $now)<p class="text-xs text-slate-600">{{ ucfirst($what) }}: {{ $h->before[$what] ?? '—' }} → {{ $now ?: '—' }}</p>@endforeach</li>
                @empty
                    <li class="py-2 text-slate-500">Nothing recorded yet.</li>
                @endforelse
            </ul>
            <x-slot:footer><button type="button" class="btn" wire:click="closeLifecycle">Cancel</button><button type="submit" form="lifecycle-form" class="btn-primary" wire:loading.attr="disabled">Save change</button></x-slot:footer>
        </x-side-panel>
    @endif
</div>
