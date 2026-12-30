<div>
    <x-page-header title="Configure role permissions" :subtitle="$role->name.' · '.$role->code" :crumbs="['Reporting & Admin', 'Role management', $role->name]">
        <a href="{{ route('roles') }}" wire:navigate class="btn">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
            All roles
        </a>
        <a href="{{ route('audit', ['search' => $role->name]) }}" wire:navigate class="btn">View audit history</a>
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif
    @if (session('notice'))<div class="mb-4 rounded-md border border-blue-200 bg-blue-50 px-4 py-2 text-sm text-blue-800" role="status">{{ session('notice') }}</div>@endif

    @if ($pending)
        @php $d = $pending->diff(); @endphp
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="status">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="font-semibold">A change to this role is waiting for a second Super Admin</p>
                    <p class="mt-1">Asked by {{ $pending->requester?->name ?? 'someone' }} {{ $pending->created_at->diffForHumans() }}: {{ count($d['added']) }} added, {{ count($d['removed']) }} removed{{ $d['scopes'] ? ', '.count($d['scopes']).' scope changes' : '' }}{{ $d['fields'] ? ', settings changed' : '' }}. The role keeps its current access until then.</p>
                </div>
                <div class="flex gap-2">
                    @if ($pending->requested_by === auth()->id())
                        <button type="button" wire:click="withdraw" wire:confirm="Withdraw this change?" class="btn">Withdraw</button>
                    @elseif (auth()->user()->isSuperAdmin())
                        <a href="{{ route('access-approvals', ['tab' => 'changes']) }}" wire:navigate class="btn-primary">Review</a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Role summary and settings --}}
    <section class="card mb-4">
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-start">
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($canEdit && ! $role->isBuiltIn())
                    <div>
                        <label class="label" for="rp-name">Role title</label>
                        <input id="rp-name" wire:model.live.debounce.500ms="name" class="input">
                        @error('name')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="rp-rank">Level</label>
                        <select id="rp-rank" wire:model.live="rank" class="input">
                            <option value="20">Staff level</option><option value="30">Manager level</option><option value="50">Admin level</option><option value="90">Senior admin level</option>
                        </select>
                    </div>
                @else
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Role</p>
                        <p class="mt-1 flex flex-wrap items-center gap-2 font-semibold text-slate-900">{{ $role->name }}
                            <span @class(['badge', 'bg-violet-100 text-violet-800' => $role->isBuiltIn(), 'bg-sky-100 text-sky-800' => ! $role->isBuiltIn()])>{{ $role->isBuiltIn() ? 'System' : 'Custom' }}</span>
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Starting point</p>
                        <p class="mt-1 text-sm text-slate-700">{{ $role->isBuiltIn() ? 'Built-in settings' : ($role->parent ? 'Inherited from '.$role->parent->name : 'Built from scratch') }}</p>
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label class="label" for="rp-desc">Description</label>
                    @if ($canEdit)
                        <textarea id="rp-desc" wire:model.live.debounce.500ms="description" rows="2" class="input"></textarea>
                    @else
                        <p id="rp-desc" class="text-sm text-slate-600">{{ $role->description ?: '—' }}</p>
                    @endif
                </div>
            </div>
            @if (! $role->isBuiltIn())
                <div class="space-y-3 rounded-lg border border-slate-200 p-4 lg:w-72">
                    @foreach (['isActive' => ['Active', 'Inactive roles give no access.'], 'protectDelete' => ['Prevent deletion', 'Must be off before deleting.']] as $prop => [$label, $hint])
                        <label class="flex items-start justify-between gap-4 {{ $canEdit ? 'cursor-pointer' : 'cursor-not-allowed opacity-70' }}">
                            <span class="text-sm text-slate-700">{{ $label }}<span class="block text-xs text-slate-500">{{ $hint }}</span></span>
                            <input type="checkbox" wire:model.live="{{ $prop }}" class="peer sr-only" role="switch" @disabled(! $canEdit)>
                            <span aria-hidden="true" class="relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]"></span>
                        </label>
                    @endforeach
                    @error('isActive')<p class="error">{{ $message }}</p>@enderror
                </div>
            @endif
        </div>
    </section>

    @if ($role->is_system)
        <div class="mb-4 flex items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-600">
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
            Super Admin always has full access to everything. It cannot be changed.
        </div>
    @elseif (! auth()->user()->isSuperAdmin())
        <div class="mb-4 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-600">You can look at this role. Only a Super Admin can change it.</div>
    @endif

    {{-- Toolbar --}}
    <section class="card mb-4 p-4">
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_auto_auto_auto] xl:items-end">
            <div>
                <label class="label" for="rp-filter">Find a screen</label>
                <input id="rp-filter" type="search" wire:model.live.debounce.250ms="filter" class="input" placeholder="e.g. tracking, grades">
            </div>
            @if ($canEdit)
                <div>
                    <label class="label" for="rp-copy">Copy permissions from</label>
                    <select id="rp-copy" wire:model.live="copyFrom" class="input xl:w-52">
                        <option value="">Choose a role</option>
                        @foreach ($otherRoles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="rp-bulk">Bulk data scope</label>
                    <select id="rp-bulk" wire:model.live="bulkScope" class="input xl:w-52">
                        <option value="">Set all screens to…</option>
                        @foreach ($scopeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <button type="button" wire:click="resetToDefault" wire:confirm="Go back to {{ $defaults['from'] ?? 'no permissions' }}? Nothing is saved until you save." class="btn w-full" @disabled(! $defaults['from'] && ! $permissions)>Reset to default</button>
                </div>
            @endif
        </div>
        <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500" aria-label="Legend">
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-400" aria-hidden="true"></span>Base role: as built in</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-sky-500" aria-hidden="true"></span>Inherited: same as the role it came from</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>Modified (local): changed here</li>
            <li class="flex items-center gap-1.5"><svg class="h-3 w-3 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>Protected: only a Super Admin grants it</li>
        </ul>
    </section>

    @if (in_array('custom', $scopes, true))
        <section class="card mb-4" aria-labelledby="rp-custom">
            <h2 id="rp-custom" class="font-semibold text-slate-900">Custom selection</h2>
            <p class="mb-3 text-sm text-slate-500">Screens set to “Custom selection” reach everyone in these departments and offices, and these people.</p>
            <div class="grid gap-4 md:grid-cols-3">
                @foreach (['departments' => ['Departments', $departments->pluck('name', 'id')], 'offices' => ['Offices', $offices->mapWithKeys(fn ($o) => [$o => $o])], 'employees' => ['People', $people->mapWithKeys(fn ($p) => [$p->id => $p->display_name.' ('.$p->employee_code.')'])]] as $kind => [$label, $options])
                    <fieldset class="min-w-0">
                        <legend class="label">{{ $label }}</legend>
                        <div class="max-h-48 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-3 text-sm">
                            @forelse ($options as $value => $text)
                                <label class="flex items-center gap-2" wire:key="cs-{{ $kind }}-{{ $loop->index }}"><input type="checkbox" value="{{ $value }}" wire:model.live="custom.{{ $kind }}" @disabled(! $canEdit)> <span class="truncate">{{ $text }}</span></label>
                            @empty
                                <p class="text-slate-500">Nothing to choose yet.</p>
                            @endforelse
                        </div>
                    </fieldset>
                @endforeach
            </div>
            @error('custom')<p class="error mt-2">{{ $message }}</p>@enderror
        </section>
    @endif

    {{-- The matrix --}}
    <section class="card p-0">
        <div class="overflow-x-auto">
            <table class="table-stack min-w-full text-sm">
                <caption class="sr-only">Permissions of {{ $role->name }}. Each row is a screen with its inheritance status; columns are Create, Read, Update, Delete, data scope and special actions.</caption>
                <thead class="sticky top-0 z-10 bg-slate-50">
                    <tr class="border-b border-slate-200">
                        <th scope="col" class="th min-w-48 bg-slate-50 md:sticky md:left-0 md:z-[2]">Module / screen</th>
                        @foreach ($crud as $label)<th scope="col" class="th px-2 text-center">{{ $label }}</th>@endforeach
                        <th scope="col" class="th">Data access scope</th>
                        <th scope="col" class="th">Special actions</th>
                    </tr>
                </thead>
                @forelse ($modules as $moduleKey => $module)
                    <tbody x-data="{ open: true }" class="divide-y divide-slate-100 border-b border-slate-200" wire:key="mod-{{ $moduleKey }}">
                        <tr class="bg-slate-50/70">
                            <th scope="colgroup" colspan="7" class="px-4 py-2 text-left">
                                <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-600 hover:text-slate-900">
                                    <svg class="h-4 w-4 transition-transform" :class="open ? '' : '-rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    {{ $module['label'] }}
                                    <span class="font-normal normal-case text-slate-400">{{ count($module['branches']) }} {{ \Illuminate\Support\Str::plural('screen', count($module['branches'])) }}</span>
                                </button>
                            </th>
                        </tr>
                        @foreach ($module['branches'] as $branchKey => $branch)
                            @php
                                $status = $this->rowStatus($branchKey, $defaults);
                                $special = array_values(array_diff($branch['actions'], \App\Support\Access::CRUD));
                                $hasView = in_array("$branchKey.view", $permissions, true);
                                $isSensitive = ($branch['sensitive'] ?? false) || collect($branch['actions'])->contains(fn ($a) => \App\Support\Access::isSensitive("$branchKey.$a"));
                            @endphp
                            <tr x-show="open" wire:key="row-{{ $branchKey }}" class="align-middle hover:bg-slate-50/60">
                                <th scope="row" class="td stack-title max-w-52 bg-white text-left font-normal md:sticky md:left-0 md:z-[1]">
                                    <span class="font-medium text-slate-800">{{ $branch['label'] }}</span>
                                    @if ($isSensitive)<span class="badge ml-1 bg-rose-100 text-rose-800">Sensitive data</span>@endif
                                    @if (($branch['risk'] ?? null) === 'high')<span class="badge ml-1 bg-orange-100 text-orange-800">High risk</span>@endif
                                    <span class="mt-1 flex items-center gap-1.5 text-xs">
                                        @switch($status)
                                            @case('locked')<span class="h-2 w-2 rounded-full bg-violet-500" aria-hidden="true"></span><span class="text-violet-800">Locked</span>@break
                                            @case('modified')<span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span><span class="font-medium text-amber-800">Modified (local)</span>@break
                                            @case('inherited')<span class="h-2 w-2 rounded-full bg-sky-500" aria-hidden="true"></span><span class="text-sky-800">Inherited</span>@break
                                            @default<span class="h-2 w-2 rounded-full bg-slate-400" aria-hidden="true"></span><span class="text-slate-600">Base role</span>
                                        @endswitch
                                    </span>
                                    @isset($branch['hint'])<span class="mt-0.5 block text-xs text-slate-500">{{ $branch['hint'] }}</span>@endisset
                                </th>
                                @foreach ($crud as $action => $label)
                                    @php $key = "$branchKey.$action"; $protected = \App\Support\Access::isProtected($key); @endphp
                                    <td class="td text-center md:px-2" data-label="{{ $label }}">
                                        @if (in_array($action, $branch['actions'], true))
                                            <label class="inline-flex min-h-9 min-w-9 items-center justify-center gap-1 {{ $canEdit ? 'cursor-pointer' : 'cursor-not-allowed' }}" @if ($protected) title="Protected: only a Super Admin grants this" @endif>
                                                <input type="checkbox" class="h-4 w-4 rounded border-slate-300 accent-[var(--brand)]" @checked(in_array($key, $permissions, true)) @disabled(! $canEdit) wire:click="toggle('{{ $key }}')" aria-label="{{ $label }}: {{ $branch['label'] }}">
                                                @if ($protected)<svg class="h-3 w-3 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>@endif
                                            </label>
                                        @else
                                            <span class="text-slate-300"><span aria-hidden="true">—</span><span class="sr-only">Not available</span></span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="td md:px-3" data-label="Data scope">
                                    @if ($branch['scoped'] ?? false)
                                        <select wire:model.live="scopes.{{ $branchKey }}" class="input h-9 w-36 py-1 text-xs" @disabled(! $canEdit || ! $hasView) aria-label="Data access scope: {{ $branch['label'] }}">
                                            @foreach ($scopeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                        </select>
                                    @else
                                        <span class="text-xs text-slate-500" title="Setup screens are company-wide">Company-wide</span>
                                    @endif
                                </td>
                                <td class="td md:px-3" data-label="Special actions">
                                    <div class="flex flex-wrap justify-end gap-1.5 md:justify-start">
                                        @forelse ($special as $action)
                                            @php $key = "$branchKey.$action"; $on = in_array($key, $permissions, true); $protected = \App\Support\Access::isProtected($key); @endphp
                                            <label @class([
                                                'inline-flex min-h-8 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs',
                                                'border-[var(--brand)] bg-[var(--brand)]/10 text-slate-900' => $on,
                                                'border-slate-200 bg-white text-slate-600' => ! $on,
                                                'cursor-pointer' => $canEdit, 'cursor-not-allowed opacity-80' => ! $canEdit,
                                            ]) @if ($protected) title="Protected: only a Super Admin grants this" @endif>
                                                <input type="checkbox" class="h-3.5 w-3.5 accent-[var(--brand)]" @checked($on) @disabled(! $canEdit) wire:click="toggle('{{ $key }}')">
                                                {{ ['export' => 'Export allowed', 'approve' => 'Approval authority', 'publish' => 'Publish', 'reassign' => 'Reassign requests', 'override' => 'Override decisions', 'invite' => 'Invite to portal', 'sensitive' => 'Unmasked sensitive data'][$action] ?? $actionLabels[$action] }}
                                                @if ($protected)<svg class="h-3 w-3 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-label="Protected"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>@endif
                                            </label>
                                        @empty
                                            <span class="text-xs text-slate-400">None</span>
                                        @endforelse
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="7" class="td py-8 text-center text-slate-500">No screen matches “{{ $filter }}”.</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </section>

    {{-- Save bar --}}
    <div @class(['mt-4 rounded-xl border bg-white/95 p-4 backdrop-blur', 'sticky bottom-0 z-20 border-[var(--brand)] shadow-lg' => $dirty, 'border-slate-200' => ! $dirty])>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <p class="text-xs text-slate-500">
                @if ($lastChange)
                    Last modified by <span class="font-medium text-slate-700">{{ $lastChange->actor_name ?? 'System' }}</span> on {{ $lastChange->created_at->format('d M Y, H:i') }} ({{ $lastChange->event }}).
                @else
                    No changes recorded yet.
                @endif
                Ticking an action also ticks Read. Unticking Read clears the screen.
                @if ($dirty)<span class="mt-1 block font-medium text-[var(--brand)]" role="status">You have unsaved changes.</span>@endif
            </p>
            @if ($canEdit)
                <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <div class="sm:w-72">
                        <label class="label" for="rp-reason">Reason for the change</label>
                        <input id="rp-reason" wire:model="reason" class="input" placeholder="{{ $sole ? 'Recorded in the audit log' : 'Shown to the approving Super Admin' }}">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" wire:click="discard" class="btn" @disabled(! $dirty)>Discard</button>
                        <button type="button" wire:click="save" class="btn-primary" @disabled(! $dirty) wire:loading.attr="disabled" wire:target="save">{{ $sole ? 'Save changes' : 'Send to another Super Admin' }}</button>
                    </div>
                </div>
            @endif
        </div>
        @if ($canEdit && ! $sole)
            <p class="mt-2 text-xs text-slate-600">Four-eyes rule: nobody approves their own change to a role. This change goes to {{ $approvers->join(', ', ' or ') }} (Super {{ str('Admin')->plural($approvers->count()) }}) in My approvals, and applies once one of them approves.</p>
        @endif
        @if ($canEdit && $sole && $dirty)
            <p class="mt-2 text-xs text-amber-700">You are the only Super Admin, so the change applies at once, is flagged in the audit log, and Admins are told.</p>
        @endif
    </div>
</div>
