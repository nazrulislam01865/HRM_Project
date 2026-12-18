<div>
    <x-page-header title="Employee Role, Grade & Reporting Assignment" subtitle="Assign department, position, grade and line manager during onboarding, promotion or transfer." :crumbs="['Master Data Setup', 'Onboarding & profile', 'Role & Reporting Assignment']">
        <span class="badge bg-blue-50 text-blue-700 ring-1 ring-blue-200">Onboarding / Promotion / Transfer</span>
    </x-page-header>

    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-700">{{ session('status') }}</p>
    @endif

    <form wire:submit="save" class="card">
        <div class="grid gap-8 lg:grid-cols-2">
            {{-- Left: who and what --}}
            <div class="space-y-5">
                <div>
                    <label class="label" for="ra-employee">Employee <span class="text-red-600">*</span></label>
                    <select id="ra-employee" wire:model.live="employeeId" class="input">
                        <option value="">Select an employee</option>
                        @foreach ($employees as $e)
                            <option value="{{ $e->id }}">{{ $e->display_name }} ({{ $e->employee_code }}){{ $e->position ? ' | '.$e->position->name : '' }}{{ $e->department ? ', '.$e->department->name : '' }}</option>
                        @endforeach
                    </select>
                    @error('employeeId') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <span class="label">Action Type <span class="text-red-600">*</span></span>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Action type">
                        @foreach (\App\Models\EmployeeAssignment::ACTIONS as $key => $label)
                            <button type="button" wire:click="setAction('{{ $key }}')" role="radio" aria-checked="{{ $actionType === $key ? 'true' : 'false' }}"
                                @class(['rounded-full border px-4 py-1.5 text-sm font-medium', 'border-[var(--brand)] bg-[var(--brand)] text-white' => $actionType === $key, 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => $actionType !== $key])>{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label class="label" for="ra-dept">Department <span class="text-red-600">*</span></label>
                    <select id="ra-dept" wire:model.live="departmentId" class="input">
                        <option value="">Select a department</option>
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </select>
                    @error('departmentId') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label" for="ra-position">Position <span class="text-red-600">*</span></label>
                    <select id="ra-position" wire:model.live="positionId" class="input" @disabled(! $departmentId)>
                        <option value="">{{ $departmentId ? 'Select a position' : 'Select a department first' }}</option>
                        @foreach ($positions as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->code }})</option>
                        @endforeach
                    </select>
                    @error('positionId') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label" for="ra-grade">Assigned Grade <span class="text-red-600">*</span>
                        @if ($defaultGrade && $gradeId === $defaultGrade->id)
                            <span class="badge ml-2 bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">Position Default</span>
                        @endif
                    </label>
                    <select id="ra-grade" wire:model.live="gradeId" class="input">
                        <option value="">Select a grade</option>
                        @foreach ($grades as $g)
                            <option value="{{ $g->id }}">Grade {{ $g->level }} - {{ $g->name }}</option>
                        @endforeach
                    </select>
                    @if ($defaultGrade)
                        <p class="mt-1 text-xs text-slate-500">Auto-filled from Position Default Grade (Grade {{ $defaultGrade->level }}). Editable for grade increment.</p>
                    @endif
                    @error('gradeId') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Right: reporting line --}}
            <div class="space-y-5">
                <div>
                    <label class="label" for="ra-manager">Direct Line Manager (Employee)</label>
                    <select id="ra-manager" wire:model.live="managerId" class="input">
                        <option value="">No line manager</option>
                        @foreach ($employees->where('id', '!=', $employeeId)->where('department_id', $departmentId) as $m)
                            <option value="{{ $m->id }}">{{ $m->display_name }} ({{ $m->employee_code }}){{ $m->position ? ' | '.$m->position->name : '' }}</option>
                        @endforeach
                    </select>
                    @error('managerId') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label" for="ra-date">Effective Date <span class="text-red-600">*</span></label>
                    <input id="ra-date" type="date" wire:model="effectiveDate" class="input">
                    @error('effectiveDate') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label" for="ra-remarks">Remarks</label>
                    <textarea id="ra-remarks" wire:model="remarks" rows="3" class="input" placeholder="Reason or notes for this change"></textarea>
                    @error('remarks') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div class="rounded-xl border border-blue-200 bg-blue-50 p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-blue-900">Live Reporting Preview</h2>
                        <span class="badge bg-blue-600 text-white">Live</span>
                    </div>
                    @if ($employee)
                        <div class="rounded-lg bg-white p-3 shadow-sm">
                            @if ($manager)
                                <p class="font-medium">{{ $manager->display_name }}</p>
                                <p class="text-xs text-slate-500">{{ $manager->employee_code }} · {{ $manager->position?->name ?? 'No position' }}</p>
                            @else
                                <p class="text-sm text-slate-500">No line manager selected</p>
                            @endif
                        </div>
                        <div class="my-1 flex justify-center text-blue-500" aria-hidden="true">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                        </div>
                        <div class="rounded-lg bg-white p-3 shadow-sm ring-2 ring-blue-300">
                            <p class="font-medium">{{ $employee->display_name }}</p>
                            <p class="text-xs text-slate-500">{{ $employee->employee_code }} · {{ $selectedPosition?->name ?? 'No position yet' }}{{ $selectedDepartment ? ' ('.$selectedDepartment->name.')' : '' }}</p>
                        </div>
                    @else
                        <p class="text-sm text-blue-800">Select an employee to see who they will report to.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="mt-6 flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
            <button type="button" wire:click="cancel" class="btn">Cancel</button>
            @can('role_assignments.update')<button type="submit" class="btn-primary">Confirm &amp; Save Assignment</button>@endcan
        </div>
    </form>

    <div class="card mt-6 overflow-hidden p-0">
        <h2 class="border-b border-slate-200 px-4 py-3 text-sm font-semibold">Recent assignments</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr><th class="px-4 py-2 font-medium">Date</th><th class="px-4 py-2 font-medium">Employee</th><th class="px-4 py-2 font-medium">Action</th><th class="px-4 py-2 font-medium">Now</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($history as $h)
                        <tr wire:key="hist-{{ $h->id }}">
                            <td class="px-4 py-2 text-slate-500">{{ $h->effective_date->format('j M Y') }}</td>
                            <td class="px-4 py-2">{{ $h->employee?->display_name }}</td>
                            <td class="px-4 py-2">{{ \App\Models\EmployeeAssignment::ACTIONS[$h->action_type] ?? $h->action_type }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $h->after['position'] ?? '—' }}, {{ $h->after['department'] ?? '—' }} · {{ $h->after['grade'] ?? '—' }}{{ ! empty($h->after['manager']) ? ' · reports to '.$h->after['manager'] : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">No assignments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
