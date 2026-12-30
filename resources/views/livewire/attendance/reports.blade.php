<div>
    <x-page-header title="Leave and attendance reports" subtitle="One month at a time, for the people you can see." :crumbs="['Attendance', 'Month end', 'Leave and attendance reports']">
        @if ($mayExport)<button type="button" wire:click="export" wire:loading.attr="disabled" class="btn">Export CSV</button>@endif
    </x-page-header>
    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <div><label class="label" for="type">Report</label><select id="type" wire:model.live="type" class="input">@foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        @include('livewire.attendance.month-filter')
        <div><label class="label" for="dep">Department</label><select id="dep" wire:model.live="department" class="input"><option value="">All</option>@foreach ($departments as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
        <div><label class="label" for="q">Name or ID</label><input id="q" type="search" wire:model.live.debounce.400ms="search" class="input"></div>
    </div>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr>@foreach ($headings as $h)<th class="th">{{ $h }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr>@foreach ($row as $cell)<td class="td">{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($headings) }}" class="td text-center text-slate-500">No data for these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
