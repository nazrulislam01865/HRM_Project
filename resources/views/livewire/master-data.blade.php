<div>
    <x-page-header title="Departments & positions" subtitle="Master data used by the employee form dropdowns" :crumbs="['Master Data Setup', 'Departments & positions']" />
    <div class="grid gap-6 md:grid-cols-2">
        <section class="card">
            <h2 class="mb-3 font-semibold">Departments</h2>
            <form wire:submit="addDepartment" class="mb-3 flex gap-2">
                <input wire:model="departmentName" placeholder="Department name" class="input">
                <button class="btn-primary">Add</button>
            </form>
            @error('departmentName') <p class="error mb-2">{{ $message }}</p> @enderror
            <ul class="divide-y divide-slate-100">
                @forelse ($departments as $department)
                    <li class="flex items-center justify-between py-2">
                        <span @class(['text-slate-400 line-through' => ! $department->is_active])>{{ $department->name }}</span>
                        <button wire:click="toggleDepartment({{ $department->id }})" class="btn">{{ $department->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </li>
                @empty
                    <li class="py-2 text-sm text-slate-500">No departments yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">Positions by department</h2>
            <form wire:submit="addPosition" class="mb-4 space-y-2">
                <select wire:model="selectedDepartmentId" class="input">
                    <option value="">Select department</option>
                    @foreach ($departments->where('is_active', true) as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('selectedDepartmentId') <p class="error">{{ $message }}</p> @enderror
                <div class="flex gap-2">
                    <input wire:model="positionName" placeholder="Position name" class="input">
                    <button class="btn-primary">Add</button>
                </div>
                @error('positionName') <p class="error">{{ $message }}</p> @enderror
            </form>
            @foreach ($departments as $department)
                <div class="mb-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $department->name }}</h3>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($department->positions as $position)
                            <li class="flex items-center justify-between py-1.5">
                                <span @class(['text-slate-400 line-through' => ! $position->is_active])>{{ $position->name }}</span>
                                <button wire:click="togglePosition({{ $position->id }})" class="btn">{{ $position->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </li>
                        @empty
                            <li class="py-1 text-sm text-slate-500">No positions.</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        </section>
    </div>
</div>
