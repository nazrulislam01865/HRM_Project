<div>
    <x-page-header title="Users, roles & access" subtitle="Create custom roles and choose what each can do" :crumbs="['Reporting & Admin', 'Roles & access']" />
    <div class="grid gap-6 md:grid-cols-2">
        <section class="card">
            <h2 class="mb-3 font-semibold">Roles</h2>
            <ul class="divide-y divide-slate-100">
                @foreach ($roles as $role)
                    <li class="flex items-center justify-between py-2">
                        <span>{{ $role->name }} @if ($role->is_system)<span class="badge bg-slate-100 text-slate-600">System</span>@endif</span>
                        @unless ($role->is_system)
                            <span class="flex gap-2">
                                <button wire:click="edit({{ $role->id }})" class="btn">Edit</button>
                                <button wire:click="delete({{ $role->id }})" wire:confirm="Delete this role?" class="btn text-red-600">Delete</button>
                            </span>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">{{ $editingId ? 'Edit role' : 'New role' }}</h2>
            <form wire:submit="save" class="space-y-3">
                <input wire:model="name" placeholder="Role name" class="input">
                @error('name') <p class="error">{{ $message }}</p> @enderror
                <div class="space-y-1">
                    @foreach ($allPermissions as $key => $label)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="permissions" value="{{ $key }}"> {{ $label }}
                        </label>
                    @endforeach
                </div>
                <div class="flex gap-2">
                    <button class="btn-primary">Save</button>
                    @if ($editingId) <button type="button" wire:click="cancel" class="btn">Cancel</button> @endif
                </div>
            </form>
        </section>
    </div>
</div>
