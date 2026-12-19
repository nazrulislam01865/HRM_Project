<div>
    <x-page-header title="User role assignment" subtitle="Give people one or more roles, permanent or temporary. Access combines; the highest permission wins. A Super Admin approves every role." :crumbs="['Reporting & Admin', 'User role assignment']">
        @can('audit.view')
            <a href="{{ route('audit') }}" wire:navigate class="btn">Access audit log</a>
        @endcan
        @can('users.update')
            <button type="button" wire:click="openBulk" class="btn" @disabled(! $selected)>Bulk update roles @if ($selected)<span class="badge bg-[var(--brand)] text-white">{{ count($selected) }}</span>@endif</button>
            <button type="button" wire:click="openAssign" class="btn-primary">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Assign role
            </button>
        @endcan
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ session('error') }}</div>@endif

    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-tile label="People with access" :value="$stats['people']" hint="Active accounts" tone="blue">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="Several roles" :value="$stats['multiple']" hint="Main role plus extra" tone="violet" :href="route('users', ['type' => 'multiple'])">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M6.429 9.75L2.25 12l4.179 2.25m0-4.5l5.571 3 5.571-3m-11.142 0L2.25 7.5 12 2.25l9.75 5.25-4.179 2.25m0 0L21.75 12l-4.179 2.25m0 0l4.179 2.25L12 21.75 2.25 16.5l4.179-2.25m11.142 0l-5.571 3-5.571-3"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="Temporary roles" :value="$stats['temporary']" :hint="$stats['expiring'].' ending within 7 days'" tone="amber" :href="route('users', ['type' => 'expiring'])">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="Waiting for approval" :value="$stats['pending']" hint="Role requests" tone="green" :href="auth()->user()->isSuperAdmin() ? route('access-approvals') : route('users', ['type' => 'pending'])">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></x-slot:icon>
        </x-stat-tile>
    </div>

    {{-- Filters --}}
    <section class="card mb-4 p-4" aria-label="Filters">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
            <div class="sm:col-span-2 lg:col-span-1">
                <label class="label" for="um-search">Search</label>
                <input id="um-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Name or email" class="input">
            </div>
            <div>
                <label class="label" for="um-dept">Department</label>
                <select id="um-dept" wire:model.live="departmentFilter" class="input">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="um-role">Role</label>
                <select id="um-role" wire:model.live="roleFilter" class="input">
                    <option value="">All roles</option>
                    @foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="um-type">Assignment type</label>
                <select id="um-type" wire:model.live="type" class="input">
                    <option value="">Any</option>
                    <option value="permanent">Permanent only</option>
                    <option value="temporary">Has a temporary role</option>
                    <option value="expiring">Temporary, ending in 7 days</option>
                    <option value="multiple">Several roles</option>
                    <option value="pending">Waiting for approval</option>
                </select>
            </div>
            <div>
                <label class="label" for="um-scope">Visibility scope</label>
                <select id="um-scope" wire:model.live="scopeFilter" class="input">
                    <option value="">Any</option>
                    @foreach ($scopeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
        </div>
        @if ($search || $departmentFilter || $roleFilter || $type || $scopeFilter)
            <button type="button" wire:click="clearFilters" class="mt-3 text-sm font-medium text-[var(--brand)] hover:underline">Clear filters</button>
        @endif
    </section>

    <section class="card p-0">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
            <h2 class="font-semibold text-slate-900">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('person', $rows->count()) }}</h2>
            @if ($selected)
                <div class="flex flex-wrap items-center gap-3" role="status">
                    <span class="text-sm text-slate-700">{{ count($selected) }} selected</span>
                    @can('users.update')<button type="button" wire:click="openBulk" class="btn-primary px-3 py-1.5 text-sm">Assign a role to them</button>@endcan
                    <button type="button" wire:click="$set('selected', [])" class="text-sm text-slate-600 hover:underline">Clear</button>
                </div>
            @else
                @can('users.update')<p class="text-xs text-slate-500">Tick people to give them all the same role at once.</p>@endcan
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        @can('users.update')<th scope="col" class="th w-10"><span class="sr-only">Select</span></th>@endcan
                        <th scope="col" class="th">Employee</th>
                        <th scope="col" class="th">Roles</th>
                        <th scope="col" class="th">Effective / expiry</th>
                        <th scope="col" class="th">Visibility scope</th>
                        <th scope="col" class="th">Status</th>
                        <th scope="col" class="th"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        @php
                            $u = $row->user;
                            $refusal = $this->refusal($u);
                            $canManage = $refusal === null && auth()->user()->can('users.update');
                            $roleCount = 1 + $row->extras->count();
                        @endphp
                        <tr wire:key="user-{{ $u->id }}" class="align-top">
                            @can('users.update')
                                <td class="td" @if ($canManage && $u->is_active) data-label="Select" @endif>@if ($canManage && $u->is_active)<input type="checkbox" wire:model.live="selected" value="{{ $u->id }}" class="h-4 w-4 accent-[var(--brand)]" aria-label="Select {{ $u->name }}">@endif</td>
                            @endcan
                            <td class="td stack-title">
                                <p class="font-medium text-slate-900">{{ $u->name }}</p>
                                <p class="text-xs text-slate-500">{{ $u->email }}</p>
                                @if ($row->employee?->department)<p class="text-xs text-slate-500">{{ $row->employee->department->name }}</p>@endif
                            </td>
                            <td class="td" data-label="Roles">
                                <div class="flex max-w-xs flex-wrap justify-end gap-1 md:justify-start">
                                    <span class="badge bg-slate-800 text-white" title="Main role">{{ $u->role?->name ?? 'No role' }}</span>
                                    @foreach ($row->extras as $a)
                                        <span @class(['badge', 'bg-amber-100 text-amber-900' => $a->kind === 'temporary', 'bg-sky-100 text-sky-900' => $a->kind !== 'temporary'])
                                              title="{{ $a->kind === 'temporary' ? 'Temporary until '.$a->ends_on->format('d M Y') : 'Extra role' }}{{ $a->scope ? ' · '.$scopeLabels[$a->scope] : '' }}">
                                            {{ $a->role->name }}@if ($a->kind === 'temporary')<span class="sr-only"> (temporary)</span> <svg class="inline h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>@endif
                                        </span>
                                    @endforeach
                                    @foreach ($row->upcoming as $a)
                                        <span class="badge border border-dashed border-slate-300 text-slate-600" title="Starts {{ $a->starts_on->format('d M Y') }}">{{ $a->role->name }} from {{ $a->starts_on->format('d M') }}</span>
                                    @endforeach
                                    @if ($roleCount > 1)
                                        <span class="badge bg-violet-100 text-violet-800" title="Several roles: access is combined and the highest permission wins">Combined</span>
                                    @endif
                                </div>
                            </td>
                            <td class="td whitespace-nowrap" data-label="Effective / expiry">
                                @if ($row->nextEnd)
                                    @php $left = $row->nextEnd->daysLeft(); @endphp
                                    <span>
                                        <span @class(['block font-medium', 'text-red-700' => $left <= 1, 'text-amber-700' => $left > 1 && $left <= 7, 'text-slate-700' => $left > 7])>{{ $left === 0 ? 'Ends today' : ($left === 1 ? 'Ends tomorrow' : 'Expiring in '.$left.' days') }}</span>
                                        <span class="block text-xs text-slate-500">{{ $row->nextEnd->role->name }} · until {{ $row->nextEnd->ends_on->format('d M Y') }}</span>
                                    </span>
                                @else
                                    <span class="text-slate-600">Permanent</span>
                                @endif
                            </td>
                            <td class="td" data-label="Visibility">{{ $scopeLabels[$row->visibility] }}</td>
                            <td class="td" data-label="Status">
                                <span class="flex flex-wrap justify-end gap-1 md:justify-start">
                                    <span @class(['badge', 'bg-emerald-100 text-emerald-800' => $u->is_active, 'bg-slate-200 text-slate-600' => ! $u->is_active])>{{ $u->is_active ? 'Active' : 'Deactivated' }}</span>
                                    @if ($row->pending->isNotEmpty())<span class="badge bg-amber-100 text-amber-800">{{ $row->pending->count() }} waiting</span>@endif
                                </span>
                            </td>
                            <td class="td stack-actions">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <button type="button" wire:click="openDetails({{ $u->id }})" class="btn whitespace-nowrap px-2.5 py-1.5 text-xs" aria-label="Roles of {{ $u->name }}">Details</button>
                                    @if ($u->id === auth()->id())
                                        <span class="self-center text-xs text-slate-500">This is you</span>
                                    @elseif ($canManage)
                                        @if ($u->is_active)<button type="button" wire:click="openAssign({{ $u->id }})" class="btn whitespace-nowrap px-2.5 py-1.5 text-xs">Assign role</button>@endif
                                        <button type="button" wire:click="toggleActive({{ $u->id }})" wire:confirm="{{ $u->is_active ? 'Deactivate this account? They will be unable to sign in.' : 'Reactivate this account?' }}" class="btn whitespace-nowrap px-2.5 py-1.5 text-xs">{{ $u->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                    @else
                                        <span class="self-center text-xs text-slate-500" title="{{ $refusal }}">Managed by a higher role</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="td py-10 text-center text-slate-500">Nobody matches these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($myRequests->isNotEmpty())
        <section class="card mt-5">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-slate-900">{{ auth()->user()->isSuperAdmin() ? 'Role requests waiting for approval' : 'Your requests waiting for approval' }}</h2>
                @if (auth()->user()->isSuperAdmin())<a href="{{ route('access-approvals') }}" wire:navigate class="text-sm font-medium text-[var(--brand)] hover:underline">Open access approvals</a>@endif
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($myRequests as $req)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3" wire:key="req-{{ $req->id }}">
                        <div class="min-w-0 text-sm">
                            <p><span class="font-medium text-slate-900">{{ $req->role->name }}</span> for {{ $req->user->name }} <span class="badge bg-slate-100 text-slate-700">{{ \App\Models\UserRole::KINDS[$req->kind] }}</span></p>
                            <p class="text-xs text-slate-500">{{ $req->kind === 'temporary' ? $req->starts_on->format('d M Y').' – '.$req->ends_on->format('d M Y').' · ' : '' }}Asked {{ $req->created_at->diffForHumans() }}: “{{ $req->reason }}”</p>
                        </div>
                        @if ($req->requested_by === auth()->id())
                            <button type="button" wire:click="withdraw({{ $req->id }})" wire:confirm="Withdraw this request?" class="btn whitespace-nowrap px-2.5 py-1.5 text-xs">Withdraw</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($panel === 'assign')
        <x-side-panel :title="count($targetIds) > 1 ? 'Bulk update roles' : 'Assign role'" subtitle="A Super Admin approves every role before it gives access." close="closePanel">
            <form id="assign-role" wire:submit="submit" class="space-y-5">
                <div>
                    <label class="label" for="as-person">Employee <span class="text-red-600" aria-hidden="true">*</span></label>
                    @if (count($targetIds) > 1)
                        <div id="as-person" class="flex flex-wrap gap-1.5 rounded-md border border-slate-200 bg-slate-50 p-2">
                            @foreach ($targets as $t)<span class="badge bg-white text-slate-700 ring-1 ring-slate-200">{{ $t->name }}</span>@endforeach
                        </div>
                    @else
                        <select id="as-person" wire:model.live="targetIds.0" class="input" required>
                            <option value="">Choose a person</option>
                            @foreach ($pickable as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->role?->name ?? 'No role' }})</option>@endforeach
                        </select>
                    @endif
                    @error('targetIds')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @error('targetIds.*')<p class="error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="label" for="as-role">Role <span class="text-red-600" aria-hidden="true">*</span></label>
                    <select id="as-role" wire:model.live="roleId" class="input" required>
                        <option value="">Choose a role</option>
                        @foreach ($assignableRoles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    @error('roleId')<p class="error">{{ $message }}</p>@enderror
                </div>

                <fieldset>
                    <legend class="label">Assignment type</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (['permanent' => ['Extra role', 'Added to their main role'], 'temporary' => ['Temporary / acting', 'Ends on a set date'], 'main' => ['Main role', 'Replaces their main role']] as $value => [$label, $hint])
                            <label @class(['flex cursor-pointer flex-col rounded-lg border p-3 text-sm transition focus-within:ring-2 focus-within:ring-[var(--brand)]/40', 'border-[var(--brand)] bg-[var(--brand)]/5' => $kind === $value, 'border-slate-200 hover:bg-slate-50' => $kind !== $value])>
                                <span class="flex items-center gap-2 font-medium text-slate-800"><input type="radio" wire:model.live="kind" value="{{ $value }}" class="accent-[var(--brand)]">{{ $label }}</span>
                                <span class="mt-0.5 text-xs text-slate-500">{{ $hint }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('kind')<p class="error">{{ $message }}</p>@enderror
                </fieldset>

                @if ($kind !== 'main')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="label" for="as-start">Effective date <span class="text-red-600" aria-hidden="true">*</span></label>
                            <input id="as-start" type="date" wire:model.live="startsOn" min="{{ today()->toDateString() }}" class="input" required>
                            @error('startsOn')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        @if ($kind === 'temporary')
                            <div>
                                <label class="label" for="as-end">Last day <span class="text-red-600" aria-hidden="true">*</span></label>
                                <input id="as-end" type="date" wire:model.live="endsOn" min="{{ $startsOn ?: today()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" class="input" required aria-describedby="as-end-hint">
                                @error('endsOn')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <p id="as-end-hint" class="text-xs text-slate-500 sm:col-span-2">The role ends by itself after the last day. The person and whoever asked are warned 7 days and 1 day before. To keep it longer, send a new request.</p>
                        @endif
                    </div>
                    <div>
                        <label class="label" for="as-scope">Data scope override</label>
                        <select id="as-scope" wire:model="scope" class="input" aria-describedby="as-scope-hint">
                            <option value="">Use the role's own scope</option>
                            @foreach ($scopeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                        <p id="as-scope-hint" class="mt-1 text-xs text-slate-500">For this person only, e.g. an acting manager who should see one department.</p>
                    </div>
                @endif

                @if ($chosenRole && ! $chosenRole->is_system)
                    <div>
                        <label class="label" for="as-dept">Department <span class="font-normal text-slate-500">(optional)</span></label>
                        <select id="as-dept" wire:model="departmentId" class="input" aria-describedby="as-dept-hint">
                            <option value="">No extra department</option>
                            @foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                        </select>
                        <p id="as-dept-hint" class="mt-1 text-xs text-slate-500">For a team or department role: this person then sees everyone in that department as their team, not only direct reports.</p>
                        @error('departmentId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endif

                @if ($conflict ?? null)
                    <div class="rounded-lg border p-3 text-sm {{ $conflict['adds'] ? 'border-blue-200 bg-blue-50 text-blue-900' : 'border-slate-200 bg-slate-50 text-slate-700' }}" role="status">
                        <p class="font-medium">What changes for {{ $targets->first()->name }}</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5">
                            @if ($kind === 'main')
                                <li>{{ $chosenRole->name }} replaces {{ $targets->first()->role?->name ?? 'no role' }} as the main role.</li>
                            @else
                                <li>Combined with {{ implode(', ', $conflict['combined']) ?: 'no role' }}. The highest permission wins.</li>
                            @endif
                            <li>{{ $conflict['adds'] ? count($conflict['adds']).' new '.\Illuminate\Support\Str::plural('permission', count($conflict['adds'])) : 'Adds no new permission' }}{{ $conflict['overlap'] ? '; '.$conflict['overlap'].' they already have' : '' }}.</li>
                            @if ($conflict['sensitive'])<li class="font-medium text-rose-800">Opens sensitive data they cannot see today.</li>@endif
                        </ul>
                    </div>
                @endif

                <div>
                    <label class="label" for="as-reason">Reason <span class="text-red-600" aria-hidden="true">*</span></label>
                    <textarea id="as-reason" wire:model="reason" rows="3" class="input" placeholder="e.g. Covering for the line manager during annual leave" required aria-describedby="as-reason-hint"></textarea>
                    <p id="as-reason-hint" class="mt-1 text-xs text-slate-500">Shown to the approver and kept in the audit log.</p>
                    @error('reason')<p class="error">{{ $message }}</p>@enderror
                </div>
            </form>
            <x-slot:footer>
                <p class="mr-auto text-xs text-slate-500">{{ $sole ? 'You are the only Super Admin: it applies at once and is flagged.' : 'Goes to '.$approvers->join(', ', ' or ').' (Super Admin) for approval.' }}</p>
                <button type="button" wire:click="closePanel" class="btn">Cancel</button>
                <button type="submit" form="assign-role" class="btn-primary" wire:loading.attr="disabled" wire:target="submit">{{ $sole ? 'Assign role' : (auth()->user()->isSuperAdmin() ? 'Send to another Super Admin' : 'Send for approval') }}</button>
            </x-slot:footer>
        </x-side-panel>
    @endif

    @if ($panel === 'details' && ($person ?? null))
        <x-side-panel :title="'Roles of '.$person->name" :subtitle="$person->email" close="closePanel">
            <div class="space-y-5">
                <div class="rounded-lg border border-slate-200 p-4">
                    <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Main role</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ $person->role?->name ?? 'No role' }}</p>
                    <p class="mt-2 text-xs text-slate-500">Visibility: {{ $scopeLabels[\App\Livewire\UserManager::visibility($person)] }}</p>
                </div>
                <div>
                    <h3 class="mb-2 text-sm font-semibold text-slate-800">Assignments</h3>
                    @if ($canManagePerson && $history->contains(fn ($a) => $a->status === 'active' && $a->kind !== 'main'))
                        <div class="mb-3">
                            <label class="label" for="rv-reason">Reason for removing a role</label>
                            <input id="rv-reason" wire:model="revokeReason" class="input" placeholder="Needed before you press Remove">
                            @error('revokeReason')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <ul class="space-y-2">
                        @forelse ($history as $a)
                            <li class="rounded-lg border border-slate-200 p-3 text-sm" wire:key="hist-{{ $a->id }}">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-900">{{ $a->role?->name }} <span class="badge bg-slate-100 text-slate-700">{{ \App\Models\UserRole::KINDS[$a->kind] }}</span></p>
                                        <p class="text-xs text-slate-500">
                                            @if ($a->kind !== 'main'){{ $a->starts_on->format('d M Y') }} – {{ $a->ends_on?->format('d M Y') ?? 'no end date' }}@if ($a->scope) · {{ $scopeLabels[$a->scope] }}@endif · @endif @if ($a->department){{ $a->department->name }} · @endif
                                            Asked by {{ $a->requester?->name ?? '—' }}{{ $a->decider ? ' · decided by '.$a->decider->name : '' }}
                                        </p>
                                        <p class="mt-1 text-xs text-slate-600">“{{ $a->reason }}”</p>
                                        @if ($a->decision_note)<p class="mt-1 text-xs text-slate-500">Note: {{ $a->decision_note }}</p>@endif
                                    </div>
                                    <div class="flex flex-col items-end gap-1.5">
                                        <span @class(['badge',
                                            'bg-emerald-100 text-emerald-800' => in_array($a->status, ['active', 'applied'], true),
                                            'bg-amber-100 text-amber-800' => $a->status === 'pending',
                                            'bg-slate-200 text-slate-600' => ! in_array($a->status, ['active', 'applied', 'pending'], true)])>{{ \App\Models\UserRole::STATUSES[$a->status] }}</span>
                                        @if ($a->compensating)<span class="badge bg-orange-100 text-orange-800" title="Applied by the only Super Admin, without a second approver">Flagged</span>@endif
                                        @if ($a->status === 'active' && $a->kind !== 'main' && $canManagePerson)
                                            <button type="button" wire:click="revoke({{ $a->id }})" wire:confirm="Remove {{ $a->role?->name }} from {{ $person->name }} now?" class="btn px-2.5 py-1 text-xs text-red-700 hover:bg-red-50">Remove</button>
                                        @elseif ($a->status === 'pending' && $a->requested_by === auth()->id())
                                            <button type="button" wire:click="withdraw({{ $a->id }})" class="btn px-2.5 py-1 text-xs">Withdraw</button>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">Only the main role. No extra or temporary roles yet.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
            @if ($canManagePerson && $person->is_active)
                <x-slot:footer>
                    <button type="button" wire:click="openAssign({{ $person->id }})" class="btn-primary">Assign another role</button>
                </x-slot:footer>
            @endif
        </x-side-panel>
    @endif
</div>
