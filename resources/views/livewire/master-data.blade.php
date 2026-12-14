<div>
    <x-page-header title="Departments & positions" subtitle="Master data used by the employee form dropdowns" :crumbs="['Master Data Setup', 'Departments & positions']" />

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="card">
            <h2 class="mb-3 font-semibold">Departments</h2>
            <form wire:submit="addDepartment" class="mb-3 flex gap-2">
                <input wire:model="departmentName" placeholder="Department name" class="input">
                <button class="btn-primary">Add</button>
            </form>
            @error('departmentName') <p class="error mb-2">{{ $message }}</p> @enderror
            <ul class="divide-y divide-slate-100">
                @forelse ($departments as $department)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <span @class(['min-w-0 truncate text-slate-400 line-through' => ! $department->is_active])>
                            <span class="mr-2 font-mono text-xs text-slate-500">{{ $department->code }}</span>{{ $department->name }}
                        </span>
                        <button wire:click="toggleDepartment({{ $department->id }})" class="btn shrink-0">{{ $department->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </li>
                @empty
                    <li class="py-2 text-sm text-slate-500">No departments yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Positions by department</h2>
                <button type="button" wire:click="openPosition" class="btn-primary">+ Add position</button>
            </div>
            @foreach ($departments as $department)
                <div class="mb-4">
                    <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $department->code }} · {{ $department->name }}</h3>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($department->positions as $position)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="min-w-0">
                                    <p @class(['truncate font-medium', 'text-slate-400 line-through' => ! $position->is_active])>{{ $position->name }}</p>
                                    <p class="text-xs text-slate-500">
                                        <span class="font-mono">{{ $position->code }}</span>
                                        @if ($position->grade) · {{ $position->grade->name }} (Level {{ $position->grade->level }}) @endif
                                    </p>
                                </div>
                                <button wire:click="togglePosition({{ $position->id }})" class="btn shrink-0">{{ $position->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </li>
                        @empty
                            <li class="py-1 text-sm text-slate-500">No positions.</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        </section>

        <section class="card xl:col-span-2">
            <h2 class="mb-1 font-semibold">Grades</h2>
            <p class="mb-3 text-sm text-slate-500">Pay and seniority bands. The code is generated automatically (GR-001, GR-002, ...). Level 1 is the most junior.</p>
            <form wire:submit="addGrade" class="mb-3 grid gap-2 md:grid-cols-[1fr_8rem_2fr_auto]">
                <input wire:model="gradeName" placeholder="Grade name, e.g. Senior Specialist" class="input">
                <input wire:model="gradeLevel" type="number" min="1" max="99" placeholder="Level" class="input">
                <input wire:model="gradeDescription" placeholder="Description (optional)" class="input">
                <button class="btn-primary">Add grade</button>
            </form>
            @error('gradeName') <p class="error mb-1">{{ $message }}</p> @enderror
            @error('gradeLevel') <p class="error mb-1">{{ $message }}</p> @enderror
            <div class="overflow-x-auto">
                <table class="w-full min-w-[36rem] text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="py-2">Code</th><th>Name</th><th>Level</th><th>Description</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($grades as $grade)
                            <tr>
                                <td class="py-2 font-mono text-xs text-slate-500">{{ $grade->code }}</td>
                                <td @class(['text-slate-400 line-through' => ! $grade->is_active])>{{ $grade->name }}</td>
                                <td>{{ $grade->level }}</td>
                                <td class="text-slate-500">{{ $grade->description }}</td>
                                <td class="text-right">
                                    <button wire:click="toggleGrade({{ $grade->id }})" class="btn">{{ $grade->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-2 text-slate-500">No grades yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if ($showPositionModal)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:items-center"
             wire:key="position-modal" x-data x-on:keydown.escape.window="$wire.closePosition()"
             wire:click.self="closePosition">
            <div class="w-full max-w-xl rounded-2xl bg-white shadow-xl" role="dialog" aria-modal="true" aria-labelledby="add-position-title">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <h2 id="add-position-title" class="text-lg font-semibold">Add New Position</h2>
                    <button type="button" wire:click="closePosition" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100" aria-label="Close">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit="addPosition" class="space-y-5 px-6 py-5">
                    <div>
                        <label class="label" for="pos-department">Department</label>
                        <select id="pos-department" wire:model="selectedDepartmentId" class="input">
                            <option value="">Select a department</option>
                            @foreach ($activeDepartments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                        @error('selectedDepartmentId') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="label" for="pos-title">Position Title</label>
                        <input id="pos-title" wire:model="positionName" placeholder="e.g. Senior Software Engineer" class="input">
                        @error('positionName') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="label" for="pos-code">Position Code</label>
                        <input id="pos-code" wire:model="positionCode" placeholder="Leave empty to generate (POS-001)" class="input">
                        @error('positionCode') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="label" for="pos-grade">Default Grade</label>
                        <select id="pos-grade" wire:model="positionGradeId" class="input">
                            <option value="">No default grade</option>
                            @foreach ($activeGrades as $grade)
                                <option value="{{ $grade->id }}">Grade {{ $grade->level }} - {{ $grade->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Grade Master Setup: add grades above first.</p>
                        @error('positionGradeId') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <span class="label">Status</span>
                        <label class="flex items-center gap-3 text-sm">
                            <input type="checkbox" wire:model="positionActive" class="peer sr-only">
                            <span class="relative h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-emerald-500 peer-focus-visible:ring-2 peer-focus-visible:ring-brand after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                            <span>{{ $positionActive ? 'Active' : 'Inactive' }}</span>
                        </label>
                    </div>

                    <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closePosition" class="btn">Cancel</button>
                        <button type="button" wire:click="addPositionAndAddAnother" class="btn">Save &amp; Add Another</button>
                        <button type="submit" class="btn-primary">Save Position</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
