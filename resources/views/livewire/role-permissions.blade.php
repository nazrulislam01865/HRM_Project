<div>
    <x-page-header :title="$role->name" :subtitle="$role->description" :crumbs="['Access and approval', 'Roles & Permissions', $role->name]">
        <a href="{{ route('roles') }}" wire:navigate class="btn">Back</a>
        <button type="button" class="btn" wire:click="openDrawer('preview')">Preview access</button>
        @if ($editable)<button type="button" class="btn-primary" wire:click="save" wire:loading.attr="disabled" @disabled(! $dirty)>Save role</button>@endif
    </x-page-header>
    @include('livewire.leave.flash')
    @if ($role->is_system)<p class="mb-4 rounded-lg bg-violet-50 px-4 py-2 text-sm text-violet-900">This role is managed by the system. It always has full access and cannot be renamed, limited, deactivated or assigned.</p>@endif
    @if ($editable && $dirty)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-900" role="status">You have changes that are not saved yet.</p>@endif

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="stat p-4"><p class="stat-label">Permissions</p><p class="stat-value">{{ count(array_intersect_key($grants, $catalog)) }} / {{ count($catalog) }}</p></div>
        <div class="stat p-4"><p class="stat-label">Assigned employees</p><p class="stat-value">{{ $assigned->count() }}</p></div>
        <div class="stat p-4"><p class="stat-label">Status</p><p class="stat-value">{{ $role->is_active ? 'Active' : 'Inactive' }}</p></div>
        <div class="stat p-4"><p class="stat-label">Version</p><p class="stat-value">v{{ $role->version }}</p></div>
    </div>

    <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" aria-label="Role">
        @foreach (\App\Livewire\RolePermissions::TABS as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['tab whitespace-nowrap', 'tab-active' => $tab === $key]) @if ($tab === $key) aria-current="true" @endif>{{ $label }}</button>
        @endforeach
    </nav>

    @if ($tab === 'permissions')
        <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Module">
                @foreach ($counts as $name => $n)
                    <button type="button" wire:click="$set('module', '{{ $name }}')" aria-pressed="{{ $module === $name ? 'true' : 'false' }}" @class(['rounded-lg border px-3 py-2 text-left text-sm', 'border-[var(--brand)] bg-blue-50 font-semibold text-slate-900' => $module === $name && $search === '', 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' => $module !== $name || $search !== ''])><span>{{ $name }}</span> <span class="block text-xs font-normal text-slate-500">{{ $n['held'] }}/{{ $n['all'] }} actions</span></button>
                @endforeach
            </div>
            <div class="flex items-end gap-2"><label class="block"><span class="sr-only">Search feature</span><input type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="Search feature"></label><button type="button" class="btn whitespace-nowrap" wire:click="openDrawer('guide')">Scope guide</button></div>
        </div>
        <section class="card overflow-x-auto p-0">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Item / feature</th>@foreach (['View', 'Create', 'Edit', 'Delete'] as $c)<th class="th text-center">{{ $c }}</th>@endforeach<th class="th">Other actions</th><th class="th">Data scope</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($table as $group => $items)
                        <tr class="bg-slate-50/70"><th scope="colgroup" colspan="7" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $group }}</th></tr>
                        @foreach ($items as $item => $row)
                            @php
                                $held = array_intersect_key($grants, array_flip($row['actions']));
                                $used = array_unique(array_column($held, 'scope'));
                                $mixed = count(array_unique(array_map('json_encode', $held))) > 1;
                            @endphp
                            <tr wire:key="p-{{ $item }}">
                                <td class="td stack-title"><span class="font-medium text-slate-900">{{ $row['label'] }}</span><span class="block text-xs font-normal text-slate-500">{{ count($held) }}/{{ count($row['actions']) }} actions</span></td>
                                @foreach (['View', 'Create', 'Edit', 'Delete'] as $c)
                                    <td class="td text-center" data-label="{{ $c }}">
                                        @if ($key = $row['actions'][$c] ?? null)<input type="checkbox" class="h-4 w-4 rounded border-slate-300" wire:click="toggle('{{ $key }}')" @checked(isset($grants[$key])) @disabled(! $editable) aria-label="{{ $c }}: {{ $row['label'] }}" wire:key="c-{{ $key }}-{{ isset($grants[$key]) ? 1 : 0 }}">
                                        @else<span class="text-slate-300" title="Not applicable" aria-label="Not applicable">—</span>@endif
                                    </td>
                                @endforeach
                                <td class="td" data-label="Other actions"><div class="flex flex-wrap gap-x-4 gap-y-1">
                                    @forelse (array_diff_key($row['actions'], array_flip(['View', 'Create', 'Edit', 'Delete'])) as $action => $key)
                                        <label class="flex items-center gap-1.5 whitespace-nowrap" wire:key="o-{{ $key }}-{{ isset($grants[$key]) ? 1 : 0 }}"><input type="checkbox" class="h-4 w-4 rounded border-slate-300" wire:click="toggle('{{ $key }}')" @checked(isset($grants[$key])) @disabled(! $editable)> <span>{{ $action }}</span></label>
                                    @empty<span class="text-slate-300" title="Not applicable">—</span>@endforelse
                                </div></td>
                                <td class="td min-w-48" data-label="Data scope">
                                    @if (! $held)<span class="text-slate-400">No action selected</span>
                                    @else
                                        <select class="input" aria-label="Data scope: {{ $row['label'] }}" @disabled(! $editable) wire:change="applyScope('{{ $item }}', $event.target.value)" wire:key="s-{{ $item }}-{{ $mixed ? 'mixed' : $used[0] }}">
                                            @if ($mixed)<option value="" selected disabled>Mixed scopes — choose one</option>@endif
                                            @foreach ($scopes as $k => $l)<option value="{{ $k }}" @selected(! $mixed && $used[0] === $k)>{{ $l }}</option>@endforeach
                                        </select>
                                        <button type="button" class="mt-1 text-xs font-medium text-[var(--brand)] hover:underline" wire:click="openScopes('{{ $item }}', '{{ ! $mixed && in_array($used[0], \App\Support\Access::PICKED, true) ? $used[0] : '' }}')">Per-action scope</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @empty
                        <tr><td colspan="7" class="td py-8 text-center text-slate-500">No feature matches this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @elseif ($tab === 'fields')
        <section class="card overflow-x-auto p-0">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Information</th><th class="th text-center">View</th><th class="th text-center">Edit</th><th class="th">Scope</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach (config('access.fields') as $field => $def)
                        @php $f = ($fields[$field] ?? []) + ['view' => false, 'edit' => false, 'self' => false]; @endphp
                        <tr wire:key="f-{{ $field }}">
                            <td class="td stack-title"><span class="font-medium text-slate-900">{{ $def['label'] }}</span><span class="block text-xs font-normal text-slate-500">{{ $def['example'] }}</span></td>
                            <td class="td text-center" data-label="View"><input type="checkbox" class="h-4 w-4 rounded border-slate-300" wire:click="toggleField('{{ $field }}', 'view')" @checked($f['view']) @disabled(! $editable) aria-label="View: {{ $def['label'] }}" wire:key="fv-{{ $field }}-{{ (int) $f['view'] }}"></td>
                            <td class="td text-center" data-label="Edit">@if ($def['read_only'] ?? false)<span class="text-slate-300" title="Not applicable">—</span>@else<input type="checkbox" class="h-4 w-4 rounded border-slate-300" wire:click="toggleField('{{ $field }}', 'edit')" @checked($f['edit']) @disabled(! $editable) aria-label="Edit: {{ $def['label'] }}" wire:key="fe-{{ $field }}-{{ (int) $f['edit'] }}">@endif</td>
                            <td class="td" data-label="Scope"><select class="input" aria-label="Scope: {{ $def['label'] }}" wire:change="toggleField('{{ $field }}', 'self')" @disabled(! $editable || ! $f['view']) wire:key="fs-{{ $field }}-{{ (int) $f['self'] }}"><option @selected(! $f['self'])>Use permission scope</option><option @selected($f['self'])>Self only</option></select></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <p class="mt-2 text-xs text-slate-500">A field is shown only when the role also holds View on the screen it belongs to. This app stores no salary or bank data yet; those two rows take effect once it does.</p>
        <section class="card mt-5">
            <h2 class="mb-3 font-semibold text-slate-900">Field visibility preview</h2>
            <div class="mb-4 grid gap-3 sm:grid-cols-2">@include('livewire.partials.access-pickers')</div>
            @if ($report)@include('livewire.partials.access-fields', ['rows' => $report->fields()])@else<p class="text-sm text-slate-500">Choose who holds this role to see which fields would be visible.</p>@endif
        </section>
    @elseif ($tab === 'users')
        <section class="card overflow-x-auto p-0">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Employee</th><th class="th">Expiry</th><th class="th">Restriction</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($assigned as $a)
                        <tr wire:key="u-{{ $a->user->id }}"><td class="td stack-title"><span class="font-medium text-slate-900">{{ $a->user->name }}</span><span class="block text-xs font-normal text-slate-500">{{ $a->user->email }}</span></td><td class="td" data-label="Expiry">{{ $a->ends?->format('d M Y') ?? 'No expiry' }}</td><td class="td" data-label="Restriction">{{ $a->scope ? $scopes[$a->scope] : 'None' }}</td>
                            <td class="td stack-actions text-right">@can('users.view')<a class="btn" wire:navigate href="{{ route('users', ['user' => $a->user->id]) }}">Manage access</a>@endcan</td></tr>
                    @empty
                        <tr><td colspan="4" class="td py-8 text-center text-slate-500">Nobody has this role.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @elseif ($tab === 'settings')
        <section class="card max-w-xl space-y-4">
            <div><label class="label" for="sn">Role name</label><input id="sn" wire:model.blur="name" class="input" maxlength="60" @disabled(! $editable || $role->isBuiltIn())>@if ($role->isBuiltIn())<p class="mt-1 text-xs text-slate-500">Built-in roles keep their name.</p>@endif @error('name')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="ss">Status</label><select id="ss" class="input" wire:change="$set('isActive', $event.target.value === '1')" @disabled(! $editable)><option value="1" @selected($isActive)>Active</option><option value="0" @selected(! $isActive)>Inactive</option></select><p class="mt-1 text-xs text-slate-500">An inactive role gives nobody access, also not to people who already have it.</p></div>
            <div><label class="label" for="sd">Description</label><textarea id="sd" rows="3" wire:model.blur="description" class="input" maxlength="255" @disabled(! $editable)></textarea>@error('description')<p class="error">{{ $message }}</p>@enderror</div>
        </section>
    @else
        <section class="card overflow-x-auto p-0">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Version</th><th class="th">Changed at</th><th class="th">Changed by</th><th class="th">Permissions</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($versions as $v)
                        <tr wire:key="v-{{ $v->id }}"><td class="td stack-title font-medium">v{{ $v->version }}</td><td class="td" data-label="Changed at">{{ $v->created_at->format('d M Y, H:i') }}</td><td class="td" data-label="Changed by">{{ $v->author?->name ?? 'System' }}</td><td class="td" data-label="Permissions">{{ count(array_intersect_key($v->definition['grants'], $catalog)) }} / {{ count($catalog) }}</td><td class="td stack-actions text-right"><button type="button" class="btn" wire:click="openDrawer('version', {{ $v->id }})">Details</button></td></tr>
                    @empty
                        <tr><td colspan="5" class="td py-8 text-center text-slate-500">This role was not changed yet. Each save is kept here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif

    @if ($drawer === 'guide')
        <x-side-panel title="Scope guide" subtitle="Whose records an action reaches." close="closeDrawer">
            <dl class="space-y-4 text-sm">@foreach (config('access.scope_guide') as $k => [$what, $example])<div><dt class="font-semibold text-slate-900">{{ $scopes[$k] }}</dt><dd class="text-slate-700">{{ $what }}</dd><dd class="text-slate-500">{{ $example }}</dd></div>@endforeach</dl>
        </x-side-panel>
    @elseif ($drawer === 'scopes')
        @php $own = array_filter($grants, fn ($g, $k) => ($catalog[$k]['item'] ?? null) === $item, ARRAY_FILTER_USE_BOTH); $label = collect($catalog)->firstWhere('item', $item)['label'] ?? ''; @endphp
        <x-side-panel title="Per-action scope" :subtitle="$label" close="closeDrawer">
            <div class="space-y-3 text-sm">
                @foreach ($own as $key => $g)
                    <div class="grid grid-cols-2 items-center gap-3" wire:key="as-{{ $key }}"><label class="font-medium text-slate-900" for="as-{{ $key }}">{{ $catalog[$key]['action'] }}</label>
                        <select id="as-{{ $key }}" class="input" @disabled(! $editable) wire:change="applyActionScope('{{ $key }}', $event.target.value)" wire:key="ass-{{ $key }}-{{ $g['scope'] }}">@foreach ($scopes as $k => $l)<option value="{{ $k }}" @selected($g['scope'] === $k)>{{ $l }}</option>@endforeach</select>
                        @if ($g['custom'] ?? [])<p class="col-span-2 -mt-2 text-right text-xs text-slate-500">{{ collect($g['custom'])->flatMap(fn ($ids, $kind) => collect($ids)->map(fn ($id) => $lists[$kind][$id] ?? null))->filter()->implode(', ') }}</p>@endif</div>
                @endforeach
                @if ($editable)
                    <div class="border-t border-slate-200 pt-4"><label class="label" for="cs">Choose departments, branches or employees</label>
                        <select id="cs" class="input" wire:model.live="customScope"><option value="">Choose a scope…</option>@foreach (\App\Support\Access::PICKED as $k)<option value="{{ $k }}">{{ $scopes[$k] }}</option>@endforeach</select>
                        @include('livewire.partials.scope-picker', ['scope' => $customScope, 'model' => 'custom'])
                        @error('custom')<p class="error">{{ $message }}</p>@enderror
                        @if ($customScope)<button type="button" class="btn-primary mt-3 w-full" wire:click="applyPicked">Use for all selected actions</button>@endif</div>
                @endif
            </div>
        </x-side-panel>
    @elseif ($drawer === 'preview')
        <x-side-panel title="Preview access" :subtitle="$dirty ? 'With your unsaved changes.' : 'What this role alone gives.'" close="closeDrawer" wide>
            <div class="mb-4 grid gap-3 sm:grid-cols-2">@include('livewire.partials.access-pickers')
                <div><label class="label" for="pm">Module</label><select id="pm" wire:model.live="previewModule" class="input"><option value="">All modules</option>@foreach ($counts->keys() as $m)<option>{{ $m }}</option>@endforeach</select></div>
                <div><label class="label" for="ps">Search</label><input id="ps" type="search" wire:model.live.debounce.300ms="previewSearch" class="input" placeholder="Feature or action"></div></div>
            @if ($report)@include('livewire.partials.access-actions')
                <h3 class="mb-2 mt-6 font-semibold text-slate-900">Employee information</h3>@include('livewire.partials.access-fields', ['rows' => $report->fields()])
            @else<p class="text-sm text-slate-500">Choose who holds this role.</p>@endif
        </x-side-panel>
    @elseif ($drawer === 'version' && $shownVersion)
        @php $d = $shownVersion->definition; @endphp
        <x-side-panel :title="'Version '.$shownVersion->version" :subtitle="$d['name'].' · '.($d['is_active'] ? 'Active' : 'Inactive')" close="closeDrawer">
            <p class="mb-4 text-sm text-slate-600">{{ $d['description'] }}</p>
            @foreach (collect(array_intersect_key($d['grants'], $catalog))->groupBy(fn ($g, $k) => $catalog[$k]['label'], true) as $label => $actions)
                <div class="border-b border-slate-100 py-2 text-sm"><p class="font-medium text-slate-900">{{ $label }}</p>@foreach ($actions as $k => $g)<p class="flex justify-between gap-3 text-slate-600"><span>{{ $catalog[$k]['action'] }}</span><span>{{ $scopes[$g['scope']] }}</span></p>@endforeach</div>
            @endforeach
            <h3 class="mb-1 mt-4 font-semibold text-slate-900">Employee information</h3>
            @foreach (config('access.fields') as $k => $def)@php $f = $d['fields'][$k] ?? []; @endphp<p class="flex justify-between gap-3 text-sm text-slate-600"><span>{{ $def['label'] }}</span><span>{{ ($f['view'] ?? false) ? (($f['edit'] ?? false) ? 'View and edit' : 'View').(($f['self'] ?? false) ? ', self only' : '') : 'Hidden' }}</span></p>@endforeach
        </x-side-panel>
    @endif
</div>
