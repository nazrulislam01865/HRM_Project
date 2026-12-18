<div>
    <x-page-header title="Roles and access" subtitle="Each menu is a branch. Choose what every role may do on it, and how far it reaches." :crumbs="['Reporting & Admin', 'Roles & access']">
        <div class="flex overflow-hidden rounded-md border border-slate-300" role="group" aria-label="View">
            <button type="button" wire:click="setMode('edit')" @class(['px-3 py-1.5 text-sm', 'bg-[var(--brand)] text-white' => $mode === 'edit', 'bg-white text-slate-700' => $mode !== 'edit'])>Role matrix</button>
            <button type="button" wire:click="setMode('compare')" @class(['px-3 py-1.5 text-sm', 'bg-[var(--brand)] text-white' => $mode === 'compare', 'bg-white text-slate-700' => $mode !== 'compare'])>Compare roles</button>
        </div>
        @can('roles.create')
            <button type="button" wire:click="startCreate" class="btn-primary">+ New role</button>
        @endcan
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800">{{ session('error') }}</div>@endif

    @if ($mode === 'compare')
        {{-- Side by side: one column per role, letters for what it may do on each branch. --}}
        <p class="mb-3 text-sm text-slate-600">V view · C create · U update · D delete · X export · A approve · I invite · S sensitive data. Reach is shown under people-data branches.</p>
        <section class="card overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="th sticky left-0 bg-slate-50">Menu</th>
                        @foreach ($roles as $r)
                            <th class="th whitespace-nowrap text-center">{{ $r->name }}<span class="block text-[11px] font-normal normal-case text-slate-500">{{ $r->users_count }} {{ \Illuminate\Support\Str::plural('user', $r->users_count) }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($modules as $module)
                        <tr class="bg-slate-50/70"><td colspan="{{ $roles->count() + 1 }}" class="px-4 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $module['label'] }}</td></tr>
                        @foreach ($module['branches'] as $branchKey => $branch)
                            <tr>
                                <td class="td sticky left-0 bg-white">{{ $branch['label'] }}</td>
                                @foreach ($roles as $r)
                                    @php
                                        $held = collect($branch['actions'])->filter(fn ($a) => $r->is_system || in_array("$branchKey.$a", $r->permissions ?? [], true));
                                        $letters = $held->map(fn ($a) => ['view' => 'V', 'create' => 'C', 'update' => 'U', 'delete' => 'D', 'export' => 'X', 'approve' => 'A', 'invite' => 'I', 'sensitive' => 'S'][$a]);
                                    @endphp
                                    <td class="td whitespace-nowrap text-center">
                                        @if ($letters->isEmpty())
                                            <span class="text-slate-300" aria-label="No access">—</span>
                                        @else
                                            <span class="font-mono text-xs font-semibold text-slate-800">{{ $letters->implode(' ') }}</span>
                                            @if (($branch['scoped'] ?? false))
                                                <span class="block text-[11px] text-slate-500">{{ $scopeLabels[$r->scopeFor($branchKey)] }}</span>
                                            @endif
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
        <div class="grid gap-5 lg:grid-cols-[260px_minmax(0,1fr)]">
            {{-- Role list, highest rank first --}}
            <section class="card h-fit p-2">
                <ul class="space-y-1">
                    @foreach ($roles as $r)
                        <li>
                            <button type="button" wire:click="select({{ $r->id }})"
                                    @class(['flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm', 'bg-[var(--brand)] text-white' => ! $creating && $role?->id === $r->id, 'hover:bg-slate-100' => $creating || $role?->id !== $r->id])>
                                <span class="min-w-0">
                                    <span class="block truncate font-medium">{{ $r->name }}</span>
                                    <span @class(['block text-xs', 'text-white/80' => ! $creating && $role?->id === $r->id, 'text-slate-500' => $creating || $role?->id !== $r->id])>{{ $r->users_count }} {{ \Illuminate\Support\Str::plural('user', $r->users_count) }}</span>
                                </span>
                                @if ($r->is_system)
                                    <span class="badge shrink-0 bg-purple-100 text-purple-700">Full</span>
                                @elseif ($r->isBuiltIn())
                                    <span class="badge shrink-0 bg-slate-100 text-slate-600">Built-in</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card min-w-0">
                <form wire:submit="save">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                        <div class="min-w-0 flex-1">
                            @if ($creating)
                                <h2 class="font-semibold text-slate-900">New role</h2>
                                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="label" for="role-preset">Start from</label>
                                        <select id="role-preset" wire:model.live="preset" class="input">
                                            <option value="">Nothing ticked</option>
                                            @foreach ($presets as $key => $p)<option value="{{ $key }}">{{ $p['name'] }} (ready-made)</option>@endforeach
                                            @foreach ($roles as $r)<option value="role:{{ $r->id }}">Copy of {{ $r->name }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="label" for="role-name">Role name <span class="text-red-600" aria-hidden="true">*</span></label>
                                        <input id="role-name" wire:model="name" class="input" placeholder="Line Manager">
                                        @error('name') <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="label" for="role-rank">Level</label>
                                        <select id="role-rank" wire:model="rank" class="input">
                                            @foreach ($this->rankChoices() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                        </select>
                                        @error('rank') <p class="error">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                            @elseif ($role)
                                @if ($canEdit && ! $role->isBuiltIn())
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="label" for="role-name">Role name <span class="text-red-600" aria-hidden="true">*</span></label>
                                            <input id="role-name" wire:model="name" class="input">
                                            @error('name') <p class="error">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label class="label" for="role-rank">Level</label>
                                            <select id="role-rank" wire:model="rank" class="input">
                                                @foreach ($this->rankChoices() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                            </select>
                                        </div>
                                    </div>
                                @else
                                    <h2 class="font-semibold text-slate-900">{{ $role->name }}</h2>
                                    <p class="text-sm text-slate-500">{{ $role->users_count }} {{ \Illuminate\Support\Str::plural('user', $role->users_count) }}</p>
                                @endif
                            @endif
                        </div>
                        @if ($role && ! $creating && ! $role->isBuiltIn() && $canEdit)
                            @can('roles.delete')
                                <button type="button" wire:click="delete({{ $role->id }})" wire:confirm="Delete the role “{{ $role->name }}”? This cannot be undone." class="btn text-red-600">Delete role</button>
                            @endcan
                        @endif
                    </div>

                    @if ($lockReason)
                        <div class="mt-4 flex items-center gap-2 rounded-md border border-slate-200 bg-slate-50 px-4 py-2 text-sm text-slate-600">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                            {{ $lockReason }}
                        </div>
                    @endif

                    @error('permissions.*') <p class="error mt-3">{{ $message }}</p> @enderror

                    <div class="mt-4 space-y-5">
                        @foreach ($modules as $moduleKey => $module)
                            <fieldset class="min-w-0 rounded-lg border border-slate-200" wire:key="module-{{ $moduleKey }}">
                                <legend class="ml-3 px-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $module['label'] }}</legend>
                                <div class="divide-y divide-slate-100">
                                    @foreach ($module['branches'] as $branchKey => $branch)
                                        <div class="flex flex-col gap-2 px-4 py-3 xl:flex-row xl:items-center" wire:key="branch-{{ $branchKey }}">
                                            <div class="min-w-0 xl:w-64 xl:shrink-0">
                                                <p class="text-sm font-medium text-slate-800">{{ $branch['label'] }}</p>
                                                @isset($branch['hint'])<p class="text-xs text-slate-500">{{ $branch['hint'] }}</p>@endisset
                                            </div>
                                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                                @foreach ($branch['actions'] as $action)
                                                    @php
                                                        $key = "$branchKey.$action";
                                                        $protected = \App\Support\Access::isProtected($key);
                                                        $locked = ! $canEdit || ! $this->grantable($key);
                                                    @endphp
                                                    <label @class([
                                                        'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs',
                                                        'border-red-200 bg-red-50 text-red-800' => $protected,
                                                        'border-slate-200 bg-white text-slate-700' => ! $protected,
                                                        'cursor-not-allowed opacity-70' => $locked,
                                                        'cursor-pointer' => ! $locked,
                                                    ]) @if ($protected) title="Protected: only a Super Admin can grant this" @endif>
                                                        <input type="checkbox" wire:model.live="permissions" value="{{ $key }}" @disabled($locked) class="h-3.5 w-3.5">
                                                        {{ $actionLabels[$action] }}
                                                        @if ($protected)<svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-label="Protected"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>@endif
                                                    </label>
                                                @endforeach
                                                @if (($branch['scoped'] ?? false) && in_array("$branchKey.view", $permissions, true))
                                                    <label class="inline-flex max-w-full flex-wrap items-center gap-2 text-xs text-slate-600">
                                                        <span>Reach</span>
                                                        <select wire:model="scopes.{{ $branchKey }}" @disabled(! $canEdit || $role?->is_system) class="input h-8 w-auto max-w-full py-0 text-xs">
                                                            @foreach ($scopeLabels as $value => $label)<option value="{{ $value }}" @selected(($scopes[$branchKey] ?? 'all') === $value)>{{ $label }}</option>@endforeach
                                                        </select>
                                                    </label>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>

                    @if ($canEdit)
                        <div class="sticky bottom-0 mt-5 flex flex-wrap items-center gap-3 border-t border-slate-100 bg-white py-3">
                            <button type="submit" class="btn-primary">{{ $creating ? 'Create role' : 'Save changes' }}</button>
                            @if ($creating)<button type="button" wire:click="select({{ $roles->first()?->id ?? 0 }})" class="btn">Cancel</button>@endif
                            <p class="text-xs text-slate-500">Ticking any action also turns on View. Red items are protected: only a Super Admin can grant them.</p>
                        </div>
                    @endif
                </form>
            </section>
        </div>
    @endif
</div>
