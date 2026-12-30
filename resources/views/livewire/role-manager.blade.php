<div>
    <x-page-header title="Role management" subtitle="Define roles, how far they reach, and who may see sensitive data. Permissions are set per role on its permission matrix." :crumbs="['Reporting & Admin', 'Role management']">
        <div class="flex overflow-hidden rounded-md border border-slate-300" role="group" aria-label="View">
            <button type="button" wire:click="setMode('list')" aria-pressed="{{ $mode === 'list' ? 'true' : 'false' }}" @class(['px-3 py-2 text-sm', 'bg-[var(--brand)] text-white' => $mode === 'list', 'bg-white text-slate-700 hover:bg-slate-50' => $mode !== 'list'])>Roles</button>
            <button type="button" wire:click="setMode('compare')" aria-pressed="{{ $mode === 'compare' ? 'true' : 'false' }}" @class(['px-3 py-2 text-sm', 'bg-[var(--brand)] text-white' => $mode === 'compare', 'bg-white text-slate-700 hover:bg-slate-50' => $mode !== 'compare'])>Compare roles</button>
        </div>
        @if ($canManage)
            <button type="button" wire:click="openCreate" class="btn-primary">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Create new role
            </button>
        @endif
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ session('error') }}</div>@endif

    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-tile label="Total roles" :value="$stats['roles']" :hint="$stats['active'].' active'" tone="blue">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="People with access" :value="$stats['people']" hint="Active accounts" tone="green" :href="route('users')">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="Locked roles" :value="$stats['locked']" hint="System roles or deletion switched off" tone="violet">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg></x-slot:icon>
        </x-stat-tile>
        <x-stat-tile label="Pending assignee reviews" :value="$stats['pending'] + $stats['expiring']" :hint="$stats['pending'].' waiting for approval · '.$stats['expiring'].' temporary ending in 7 days'" tone="amber" :href="route('users', ['type' => $stats['pending'] ? 'pending' : 'expiring'])">
            <x-slot:icon><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></x-slot:icon>
        </x-stat-tile>
    </div>

    @if ($mode === 'compare')
        {{-- Side by side: one column per role, letters for what it may do on each menu. --}}
        <p class="mb-3 text-sm text-slate-600">V view · C create · U update · D delete · X export · A approve · I invite · S sensitive data · P publish · R reassign · O override. Field access: Co contact · Em employment · Ec emergency · Do documents · Sd signed HR documents · Me medical. Reach is shown under people-data menus.</p>
        <section class="card overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th scope="col" class="th sticky left-0 bg-slate-50">Menu</th>
                        @foreach ($allRoles as $r)
                            <th scope="col" class="th whitespace-nowrap text-center">{{ $r->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($modules as $module)
                        <tr class="bg-slate-50/70"><th scope="colgroup" colspan="{{ $allRoles->count() + 1 }}" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $module['label'] }}</th></tr>
                        @foreach ($module['branches'] as $branchKey => $branch)
                            <tr>
                                <th scope="row" class="td sticky left-0 bg-white text-left font-normal">{{ $branch['label'] }}</th>
                                @foreach ($allRoles as $r)
                                    @php
                                        $letters = collect($branch['actions'])->filter(fn ($a) => in_array("$branchKey.$a", $r->grants(), true))
                                            ->map(fn ($a) => ['view' => 'V', 'create' => 'C', 'update' => 'U', 'delete' => 'D', 'export' => 'X', 'approve' => 'A', 'invite' => 'I', 'sensitive' => 'S', 'publish' => 'P', 'reassign' => 'R', 'override' => 'O', 'contact' => 'Co', 'employment' => 'Em', 'emergency' => 'Ec', 'documents' => 'Do', 'signed_docs' => 'Sd', 'medical' => 'Me'][$a] ?? strtoupper($a[0]));
                                    @endphp
                                    <td class="td whitespace-nowrap text-center">
                                        @if ($letters->isEmpty())
                                            <span class="text-slate-300"><span aria-hidden="true">—</span><span class="sr-only">No access</span></span>
                                        @else
                                            <span class="font-mono text-xs font-semibold text-slate-800">{{ $letters->implode(' ') }}</span>
                                            @if ($branch['scoped'] ?? false)<span class="block text-[11px] text-slate-500">{{ $scopeLabels[$r->scopeFor($branchKey)] }}</span>@endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </section>
    @else
        <section class="card p-0">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <h2 class="font-semibold text-slate-900">Roles</h2>
                <label class="relative block w-full sm:w-72">
                    <span class="sr-only">Search roles</span>
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/></svg>
                    <input type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Search by name or code">
                </label>
            </div>
            <div class="overflow-x-auto">
                <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="th">Role</th>
                            <th scope="col" class="th">Default scope</th>
                            <th scope="col" class="th hidden xl:table-cell">Inheritance</th>
                            <th scope="col" class="th text-right">People</th>
                            <th scope="col" class="th">Sensitive access</th>
                            <th scope="col" class="th">Status</th>
                            <th scope="col" class="th"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($roles as $r)
                            @php
                                $refusal = $this->deleteRefusal($r);
                                $widest = $r->widestScope();
                                $sens = $r->sensitiveKeys();
                            @endphp
                            <tr wire:key="role-{{ $r->id }}" class="align-top">
                                <td class="td stack-title">
                                    <a href="{{ route('roles.permissions', $r) }}" wire:navigate class="font-semibold text-slate-900 hover:text-[var(--brand)] hover:underline">{{ $r->name }}</a>
                                    <span class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                        <span class="font-mono text-[11px] text-slate-500">{{ $r->code }}</span>
                                        @if ($r->isBuiltIn())<span class="badge bg-violet-100 text-violet-800">System</span>@else<span class="badge bg-sky-100 text-sky-800">Custom</span>@endif
                                        <span class="text-xs text-slate-500 xl:hidden">· {{ $r->is_system ? 'Locked: full access' : ($r->isBuiltIn() ? 'Base role' : ($r->parent ? 'From '.$r->parent->name : 'Built from scratch')) }}</span>
                                    </span>
                                    @if ($r->description)<p class="mt-0.5 max-w-sm text-xs text-slate-500">{{ $r->description }}</p>@endif
                                </td>
                                <td class="td whitespace-nowrap" data-label="Default scope">{{ $widest ? $scopeLabels[$widest] : '—' }}</td>
                                <td class="td hidden xl:table-cell" data-label="Inheritance">
                                    @if ($r->is_system)
                                        <span class="text-slate-600">Locked: full access</span>
                                    @elseif ($r->isBuiltIn())
                                        <span class="text-slate-600">Base role</span>
                                    @elseif ($r->parent)
                                        <span class="text-slate-600">From {{ $r->parent->name }}</span>
                                    @else
                                        <span class="text-slate-500">Built from scratch</span>
                                    @endif
                                </td>
                                <td class="td text-right tabular-nums" data-label="People">
                                    <span>{{ $r->users_count }}@if ($r->extra_count)<span class="block text-xs text-slate-500">+{{ $r->extra_count }} extra or temporary</span>@endif</span>
                                </td>
                                <td class="td" data-label="Sensitive access">
                                    @if ($sens)
                                        <span class="badge bg-rose-100 text-rose-800" title="{{ collect($sens)->map(fn ($k) => $sensitiveLabels[$k])->implode(', ') }}">Yes</span>
                                    @else
                                        <span class="badge bg-slate-100 text-slate-600">Masked</span>
                                    @endif
                                </td>
                                <td class="td" data-label="Status">
                                    <span @class(['badge', 'bg-emerald-100 text-emerald-800' => $r->is_active, 'bg-slate-200 text-slate-600' => ! $r->is_active])>{{ $r->is_active ? 'Active' : 'Inactive' }}</span>
                                    @if (in_array($r->id, $pendingChanges, true))<span class="badge mt-1 bg-amber-100 text-amber-800">Change waiting</span>@endif
                                </td>
                                <td class="td stack-actions">
                                    <div class="flex flex-wrap justify-end gap-1.5">
                                        <a href="{{ route('roles.permissions', $r) }}" wire:navigate class="btn whitespace-nowrap px-2.5 py-1.5 text-xs">{{ $canManage && ! $r->is_system ? 'Configure' : 'View' }}</a>
                                        @can('users.update')
                                            @if ($canGive($r))
                                                <a href="{{ route('users', ['assign' => $r->id]) }}" wire:navigate class="btn whitespace-nowrap px-2.5 py-1.5 text-xs">Assign</a>
                                            @endif
                                        @endcan
                                        @if ($canManage)
                                            @if ($refusal)
                                                <span class="inline-flex" title="{{ $refusal }}">
                                                    <button type="button" class="btn cursor-not-allowed px-2.5 py-1.5 text-xs text-slate-400" disabled aria-describedby="why-{{ $r->id }}">Delete</button>
                                                    <span id="why-{{ $r->id }}" class="sr-only">{{ $refusal }}</span>
                                                </span>
                                            @else
                                                <button type="button" wire:click="delete({{ $r->id }})" wire:confirm="Delete the role “{{ $r->name }}”? This cannot be undone." class="btn px-2.5 py-1.5 text-xs text-red-700 hover:bg-red-50">Delete</button>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="td py-8 text-center text-slate-500">No role matches “{{ $search }}”.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @unless ($canManage)
            <p class="mt-3 text-xs text-slate-500">You can look at roles. Only a Super Admin creates, changes or deletes them.</p>
        @endunless
    @endif

    @if ($panel)
        <x-side-panel title="Create new role" subtitle="Start from an existing role or from nothing. You choose the exact permissions next." close="closePanel">
            <form id="create-role" wire:submit="create" class="space-y-5">
                <div>
                    <label class="label" for="role-name">Role title <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="role-name" wire:model.live.debounce.400ms="name" class="input" placeholder="e.g. Payroll Officer" autofocus required aria-describedby="@error('name') role-name-error @enderror">
                    @error('name')<p id="role-name-error" class="error">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="role-code">Role code <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="role-code" wire:model.blur="code" class="input font-mono uppercase" placeholder="PAYROLL_OFFICER" required aria-describedby="role-code-hint">
                        <p id="role-code-hint" class="mt-1 text-xs text-slate-500">Made from the title. Used in reports and the audit log.</p>
                        @error('code')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="role-rank">Level</label>
                        <select id="role-rank" wire:model="rank" class="input" aria-describedby="role-rank-hint">
                            <option value="20">Staff level</option>
                            <option value="30">Manager level</option>
                            <option value="50">Admin level</option>
                            <option value="90">Senior admin level</option>
                        </select>
                        <p id="role-rank-hint" class="mt-1 text-xs text-slate-500">People manage only those ranked below them.</p>
                    </div>
                </div>
                <div>
                    <label class="label" for="role-desc">Description</label>
                    <textarea id="role-desc" wire:model="description" rows="2" class="input" placeholder="What this role is for"></textarea>
                    @error('description')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="role-parent">Inherit permissions from</label>
                    <select id="role-parent" wire:model.live="parentId" class="input" aria-describedby="role-parent-hint">
                        <option value="">Nothing (start empty)</option>
                        @foreach ($allRoles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    <p id="role-parent-hint" class="mt-1 text-xs text-slate-500">Copies that role's permissions now. “Reset to default” on the matrix goes back to them.</p>
                </div>
                <div>
                    <label class="label" for="role-scope">Default data scope</label>
                    <select id="role-scope" wire:model="defaultScope" class="input" aria-describedby="role-scope-hint">
                        @foreach (\Illuminate\Support\Arr::except($scopeLabels, ['custom']) as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <p id="role-scope-hint" class="mt-1 text-xs text-slate-500">Whose records it reaches on people-data screens. You can change it per screen later.</p>
                </div>

                <fieldset class="rounded-lg border border-slate-200 p-4">
                    <legend class="px-1 text-sm font-semibold text-slate-800">Sensitive data</legend>
                    <p class="mb-3 text-xs text-slate-500">Without these, the data is masked (for example •••• 1234).</p>
                    <div class="space-y-3">
                        @foreach ($sensitiveLabels as $key => $label)
                            <label class="flex cursor-pointer items-start justify-between gap-4">
                                <span class="text-sm text-slate-700">{{ $label }}</span>
                                <input type="checkbox" wire:model="sensitive" value="{{ $key }}" class="peer sr-only" role="switch">
                                <span aria-hidden="true" class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]"></span>
                            </label>
                        @endforeach
                        <p class="text-xs text-slate-500">Salary and compensation will be added here with the payroll module.</p>
                    </div>
                </fieldset>

                <fieldset class="rounded-lg border border-slate-200 p-4">
                    <legend class="px-1 text-sm font-semibold text-slate-800">Guardrails</legend>
                    <div class="space-y-3">
                        <label class="flex cursor-pointer items-start justify-between gap-4">
                            <span class="text-sm text-slate-700">Prevent deletion<span class="block text-xs text-slate-500">The role cannot be deleted until this is turned off.</span></span>
                            <input type="checkbox" wire:model="protectDelete" class="peer sr-only" role="switch">
                            <span aria-hidden="true" class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]"></span>
                        </label>
                        <label class="flex cursor-pointer items-start justify-between gap-4">
                            <span class="text-sm text-slate-700">Active<span class="block text-xs text-slate-500">An inactive role gives no access and cannot be assigned.</span></span>
                            <input type="checkbox" wire:model="isActive" class="peer sr-only" role="switch">
                            <span aria-hidden="true" class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]"></span>
                        </label>
                    </div>
                </fieldset>
            </form>
            <x-slot:footer>
                <button type="button" wire:click="closePanel" class="btn">Cancel</button>
                <button type="submit" form="create-role" class="btn-primary" wire:loading.attr="disabled" wire:target="create">Save &amp; configure permissions</button>
            </x-slot:footer>
        </x-side-panel>
    @endif
</div>
