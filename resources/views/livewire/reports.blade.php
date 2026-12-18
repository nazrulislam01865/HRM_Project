<div>
    <x-page-header title="Reports" subtitle="Headcount, rosters, joiners and onboarding progress. Export to CSV or print." :crumbs="['Reporting & Admin', 'Reports']" />

    <section class="card mb-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><label class="label">Report</label><select wire:model.live="type" class="input">@foreach (\App\Livewire\Reports::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
            <div><label class="label">Department</label><select wire:model.live="departmentId" class="input"><option value="">All departments</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            <div><label class="label">Joined from</label><input type="date" wire:model.live="from" class="input"></div>
            <div><label class="label">Joined to</label><input type="date" wire:model.live="to" class="input"></div>
        </div>
        <div class="mt-3 flex gap-2">@can('reports.export')<button wire:click="export" class="btn-primary">Export CSV</button>@endcan<button onclick="window.print()" class="btn">Print</button></div>
    </section>

    <section class="card overflow-x-auto p-0">
        <div class="flex items-center justify-between px-4 py-3">
            <h2 class="font-semibold">{{ \App\Livewire\Reports::TYPES[$type] }}</h2>
            <span class="text-sm text-slate-500">{{ count($rows) }} row(s) · {{ $total }} employees in company</span>
        </div>
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr>@foreach ($headings as $h)<th class="th">{{ $h }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr>@foreach ($row as $cell)<td class="td">{{ $cell ?? '—' }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($headings) }}" class="td py-6 text-center text-slate-500">No data for these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
