<div>
    <x-page-header title="Roles & Permissions" subtitle="Choose what each role can do, whose records it reaches and which employee information it sees." :crumbs="['Access and approval', 'Roles & Permissions']">
        @if ($canManage)<button type="button" wire:click="openCreate" class="btn-primary">Create role</button>@endif
    </x-page-header>
    @include('livewire.leave.flash')
    <section class="card overflow-hidden p-0">
        <div class="border-b border-slate-200 p-4"><label class="label" for="rs">Search role</label><input id="rs" type="search" wire:model.live.debounce.300ms="search" class="input max-w-sm" placeholder="Role name or description"></div>
        <div class="overflow-x-auto">
            <table class="table-stack w-full text-sm">
                <thead class="bg-slate-50"><tr><th class="th">Role</th><th class="th">Assigned employees</th><th class="th">Permissions</th><th class="th">Status</th><th class="th">Version</th><th class="th text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($roles as $role)
                        <tr wire:key="r-{{ $role->id }}">
                            <td class="td stack-title"><span class="font-medium text-slate-900">{{ $role->name }}</span><span class="block text-xs font-normal text-slate-500">{{ $role->description }}</span></td>
                            <td class="td tabular-nums" data-label="Assigned employees">{{ $assigned[$role->id] ?? 0 }}</td>
                            <td class="td tabular-nums" data-label="Permissions">{{ $role->is_system ? 'Full access' : count($role->configuration()['grants']).' / '.$total }}</td>
                            <td class="td" data-label="Status"><span class="badge {{ $role->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">{{ $role->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="td" data-label="Version">v{{ $role->version }}</td>
                            <td class="td stack-actions"><div class="flex justify-end gap-2">
                                <a href="{{ route('roles.permissions', $role) }}" wire:navigate class="btn">{{ $canManage && ! $role->is_system ? 'Configure' : 'View' }}</a>
                                @if ($canManage && ! $role->is_system)<button type="button" class="btn" wire:click="openCreate({{ $role->id }})">Clone</button>@endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="td py-8 text-center text-slate-500">No role matches this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($panel)
        <x-side-panel title="Create role" subtitle="It has no access until you choose permissions or copy them." close="closePanel">
            <form id="role-form" wire:submit="createRole" class="space-y-4">
                <div><label class="label" for="rn">Role name</label><input id="rn" wire:model="name" class="input" maxlength="60">@error('name')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="rd">Description</label><textarea id="rd" rows="3" wire:model="description" class="input" maxlength="255"></textarea>@error('description')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="rc">Copy permissions from (optional)</label><select id="rc" wire:model="copyFrom" class="input"><option value="">Start without permissions</option>@foreach ($copyable as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@error('copyFrom')<p class="error">{{ $message }}</p>@enderror</div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" class="rounded border-slate-300"> <span>Active</span></label>
            </form>
            <x-slot:footer><button type="button" class="btn" wire:click="closePanel">Cancel</button><button type="submit" form="role-form" class="btn-primary" wire:loading.attr="disabled">Create role</button></x-slot:footer>
        </x-side-panel>
    @endif
</div>
