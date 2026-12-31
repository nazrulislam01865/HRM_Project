<div>
    @php
        $field = fn ($p) => $p->display_name.($p->position ? ' - '.$p->position->name : '');
        $switch = 'relative mt-0.5 h-6 w-11 shrink-0 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[var(--brand)] peer-checked:after:translate-x-5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[var(--brand)]';
    @endphp
    <x-page-header title="Department Master Setup" subtitle="Manage company departments, assign Department Heads (HOD), and configure fallback leadership for approval workflows." :crumbs="['Settings', 'Organization', 'Departments']">
        @can('org_structure.create')
            <button type="button" wire:click="open" class="btn-primary">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Add Department
            </button>
        @endcan
        @can('org_structure.export')
            <button type="button" wire:click="export" class="btn">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                Export Department List
            </button>
        @endcan
    </x-page-header>

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800" role="status">{{ session('status') }}</div>@endif

    <div class="grid items-start gap-4">
        <div class="min-w-0">
            <div class="mb-4 max-w-sm">
                <label class="label" for="ds-search">Search</label>
                <input id="ds-search" type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="Department name or code">
            </div>

            <section class="card p-0">
                @can('org_structure.update')
                    @if ($selected)
                        <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-2.5" role="status">
                            <span class="text-sm text-slate-700">{{ count($selected) }} selected</span>
                            <button type="button" wire:click="setStatus({{ json_encode(array_map('intval', $selected)) }}, true)" class="btn px-3 py-1.5 text-sm">Switch on</button>
                            <button type="button" wire:click="setStatus({{ json_encode(array_map('intval', $selected)) }}, false)" wire:confirm="Switch these departments off? They can no longer be chosen for new employees." class="btn px-3 py-1.5 text-sm">Switch off</button>
                            <button type="button" wire:click="$set('selected', [])" class="text-sm text-slate-600 hover:underline">Clear</button>
                        </div>
                    @endif
                @endcan
                <div class="overflow-x-auto">
                    <table class="table-stack min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                @can('org_structure.update')
                                    <th scope="col" class="th w-10"><input type="checkbox" wire:click="selectAll" class="h-4 w-4 accent-[var(--brand)]" aria-label="Select all departments"></th>
                                @endcan
                                <th scope="col" class="th">Department Name &amp; Code</th>
                                <th scope="col" class="th">Branch / Location</th>
                                <th scope="col" class="th">Total Employees</th>
                                <th scope="col" class="th">Assigned HOD (Department Head)</th>
                                <th scope="col" class="th">Backup / Acting HOD</th>
                                <th scope="col" class="th">Status</th>
                                <th scope="col" class="th">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($departments as $d)
                                <tr wire:key="dept-{{ $d->id }}" class="align-middle">
                                    @can('org_structure.update')
                                        <td class="td" data-label="Select"><input type="checkbox" wire:model.live="selected" value="{{ $d->id }}" class="h-4 w-4 accent-[var(--brand)]" aria-label="Select {{ $d->name }}"></td>
                                    @endcan
                                    <td class="td stack-title"><p class="font-medium text-slate-900">{{ $d->name }}</p><p class="text-xs text-slate-500">{{ $d->code }}</p></td>
                                    <td class="td" data-label="Location">{{ $d->location ?: '—' }}</td>
                                    <td class="td whitespace-nowrap" data-label="Employees">{{ $d->employees_count }} {{ \Illuminate\Support\Str::plural('employee', $d->employees_count) }}</td>
                                    <td class="td" data-label="HOD">@if ($d->head)<x-person :employee="$d->head" :sub="$d->head->position?->name" />@else<span class="badge bg-amber-100 text-amber-800">Not assigned</span>@endif</td>
                                    <td class="td" data-label="Backup HOD">@if ($d->backupHead)<x-person :employee="$d->backupHead" :sub="$d->backupHead->position?->name" />@else<span class="text-slate-500">None</span>@endif</td>
                                    <td class="td" data-label="Status"><span @class(['badge', 'bg-emerald-100 text-emerald-800' => $d->is_active, 'bg-slate-200 text-slate-600' => ! $d->is_active])>{{ $d->is_active ? 'Active' : 'Inactive' }}</span></td>
                                    <td class="td stack-actions">
                                        <div class="flex items-center justify-end gap-2">
                                            @can('department_heads.update')
                                                <button type="button" wire:click="open({{ $d->id }})" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-[var(--brand)] hover:underline" aria-label="Edit {{ $d->name }}">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                                    Edit
                                                </button>
                                                @endcan
                                                @can('org_structure.update')
                                                <x-row-menu :label="'More actions for '.$d->name">
                                                    <button type="button" wire:click="setStatus([{{ $d->id }}], {{ $d->is_active ? 'false' : 'true' }})" role="menuitem" class="block w-full px-3 py-2 text-left hover:bg-slate-50">{{ $d->is_active ? 'Switch off' : 'Switch on' }}</button>
                                                </x-row-menu>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="td py-10 text-center text-slate-500">No department matches.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        @if ($panel)
            <x-side-panel :title="$editingId ? 'Edit Department & HOD Mapping' : 'Add Department'" :subtitle="$name ? $name.($code ? ' ('.$code.')' : '') : null" close="close">
                <form id="ds-form" wire:submit="save" class="space-y-4">
                    <div>
                        <label class="label" for="ds-name">Department Name <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="ds-name" wire:model.live.debounce.300ms="name" class="input" required>
                        @error('name')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="ds-code">Department Code <span class="text-red-600" aria-hidden="true">*</span></label>
                        <input id="ds-code" wire:model.live.debounce.300ms="code" class="input font-mono uppercase" required>
                        @error('code')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="ds-loc">Branch / Location</label>
                        <input id="ds-loc" wire:model="location" list="ds-locations" class="input" placeholder="e.g. Headquarters (Dhaka)" autocomplete="off">
                        <datalist id="ds-locations">@foreach ($locations as $loc)<option value="{{ $loc }}">@endforeach</datalist>
                    </div>
                    <div>
                        <label class="label" for="ds-head">Primary Department Head (HOD)</label>
                        <select id="ds-head" wire:model="headId" class="input">
                            <option value="">Not assigned</option>
                            @foreach ($people as $p)<option value="{{ $p->id }}">{{ $field($p) }}</option>@endforeach
                        </select>
                        @error('headId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="ds-backup">Fallback / Acting HOD</label>
                        <select id="ds-backup" wire:model="backupId" class="input">
                            <option value="">None</option>
                            @foreach ($people as $p)<option value="{{ $p->id }}">{{ $field($p) }}</option>@endforeach
                        </select>
                        @error('backupId')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <p class="text-sm font-semibold text-slate-900">Approval Flow Sync</p>
                        <label class="mt-2 flex cursor-pointer items-center gap-3">
                            <input type="checkbox" wire:model.live="syncApprovals" class="peer sr-only" role="switch">
                            <span aria-hidden="true" class="{{ $switch }}"></span>
                            <span class="text-sm text-slate-800">Enable for Workflow Fallback 1</span>
                        </label>
                        <p class="mt-2 text-xs text-slate-500">Automatically routes pending approvals to this HOD when the direct supervisor is missing or absent.</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <label class="flex cursor-pointer items-center justify-between gap-4">
                            <span class="text-sm font-medium text-slate-900">Status: {{ $isActive ? 'Active' : 'Inactive' }}</span>
                            <input type="checkbox" wire:model.live="isActive" class="peer sr-only" role="switch">
                            <span aria-hidden="true" class="{{ $switch }}"></span>
                        </label>
                        <p class="mt-1 text-xs text-slate-500">An inactive department cannot be chosen for new employees.</p>
                    </div>
                </form>
                <x-slot:footer>
                    <button type="button" wire:click="close" class="btn">Cancel</button>
                    <button type="submit" form="ds-form" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Save Changes</button>
                </x-slot:footer>
            </x-side-panel>
        @endif
    </div>
</div>
