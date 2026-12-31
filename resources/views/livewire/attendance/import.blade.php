<div>
    <x-page-header title="Import terminal punches" subtitle="Upload the CSV file of an attendance terminal. You see every problem before anything is saved." :crumbs="['Attendance', 'Setup', 'Import terminal punches']">
        <button type="button" wire:click="sample" class="btn">Download sample</button>
    </x-page-header>
    @include('livewire.leave.flash')
    @can('attendance_imports.create')
        <section class="card mb-4 p-5">
            <h2 class="mb-1 font-semibold text-slate-900">1. Choose the file</h2>
            <p class="mb-3 text-sm text-slate-600">Columns: terminal_id, time and, if the terminal knows it, type (in, break, resume, out). Without a type, the first punch of a day is the arrival and the last one the departure.</p>
            @if ($devices->isEmpty())
                <p class="text-sm text-slate-600">Add an active terminal under Attendance terminals first.</p>
            @else
                <div class="grid gap-3 lg:grid-cols-[16rem_1fr_auto] lg:items-start">
                    <div><label class="label" for="dev">Terminal</label><select id="dev" wire:model="deviceId" class="input"><option value="">Choose…</option>@foreach ($devices as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>@error('deviceId')<p class="error">{{ $message }}</p>@enderror</div>
                    <x-file-upload wire-model="file" :selected="$file" accept=".csv,text/csv" />
                    <button type="button" wire:click="readFile" wire:loading.attr="disabled" class="btn-primary">Check file</button>
                </div>
            @endif
        </section>
    @endcan

    @if ($import)
        <section class="card mb-4 p-0">
            <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><h2 class="font-semibold text-slate-900">2. Check and import</h2>
                    <p class="text-sm text-slate-600">{{ $import->file_name }}, {{ $import->device->name }}</p>
                    <p class="mt-1 flex flex-wrap gap-2 text-sm"><span class="badge bg-emerald-100 text-emerald-800">{{ $counts['new'] ?? 0 }} new</span><span class="badge bg-slate-100 text-slate-600">{{ $counts['duplicate'] ?? 0 }} already there</span><span class="badge bg-red-100 text-red-800">{{ $counts['error'] ?? 0 }} with a problem</span></p></div>
                @can('attendance_imports.create')<div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="cancel({{ $import->id }})" class="btn">Cancel</button>
                    <button type="button" wire:click="confirm({{ $import->id }})" wire:confirm="Import the new punches? Rows with a problem are left out." wire:loading.attr="disabled" @disabled(! ($counts['new'] ?? 0)) class="btn-primary">Import new punches</button>
                </div>@endcan
            </div>
            @if ($unknown->isNotEmpty())
                <div class="border-t border-slate-200 p-5"><h3 class="mb-1 font-semibold text-slate-900">Numbers nobody is linked to</h3>
                    @can('attendance_devices.update')
                        <p class="mb-3 text-sm text-slate-600">Choose who each number belongs to. It is remembered for this terminal.</p>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($unknown->take(60) as $number)
                                <div wire:key="u-{{ bin2hex($number) }}"><label class="label" for="u-{{ bin2hex($number) }}">{{ $number }}</label><select id="u-{{ bin2hex($number) }}" wire:model="link.{{ bin2hex($number) }}" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select></div>
                            @endforeach
                        </div>
                        <button type="button" wire:click="linkIds" class="btn mt-3">Save links</button>
                    @else
                        <p class="text-sm text-slate-600">{{ $unknown->implode(', ') }}</p>
                    @endcan
                </div>
            @endif
            <div class="overflow-x-auto border-t border-slate-200">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50"><tr><th class="th">Line</th><th class="th">Terminal ID</th><th class="th">Employee</th><th class="th">Time</th><th class="th">Type</th><th class="th">Result</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr wire:key="l-{{ $r['line'] }}"><td class="td tabular-nums">{{ $r['line'] }}</td><td class="td">{{ $r['id'] }}</td><td class="td">{{ $r['employee']?->display_name }}</td><td class="td whitespace-nowrap tabular-nums">{{ $r['time'] }}</td>
                                <td class="td">{{ \App\Models\AttendanceEvent::KINDS[$r['type'] ?: 'scan'] ?? $r['type'] }}</td>
                                <td class="td">@if ($r['result'] === 'error')<span class="text-red-700">{{ $r['message'] }}</span>@else<span>{{ $r['result'] === 'new' ? 'New' : 'Already there' }}</span>@endif</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($total > $rows->count())<p class="px-5 py-3 text-sm text-slate-600">Showing {{ $rows->count() }} of {{ $total }} rows, problems first. All rows are imported.</p>@endif
        </section>
    @endif

    <h2 class="mb-2 mt-6 font-semibold text-slate-900">Earlier files</h2>
    <div class="card overflow-x-auto p-0">
        <table class="w-full text-sm">
            <thead class="bg-slate-50"><tr><th class="th">When</th><th class="th">Terminal</th><th class="th">File</th><th class="th">Status</th><th class="th">Added</th><th class="th">Already there</th><th class="th">Not imported</th><th class="th">Who</th><th class="th text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($log as $i)
                    <tr wire:key="i-{{ $i->id }}"><td class="td whitespace-nowrap">{{ $i->created_at->format('d M Y, H:i') }}</td><td class="td">{{ $i->device->name }}</td><td class="td">{{ $i->file_name }}</td>
                        <td class="td">{{ \App\Models\AttendanceImport::STATUSES[$i->status] }}</td><td class="td tabular-nums">{{ $i->added }}</td><td class="td tabular-nums">{{ $i->duplicates }}</td><td class="td tabular-nums">{{ $i->refused }}</td><td class="td">{{ $i->creator?->name }}</td>
                        <td class="td text-right">@if ($i->status === 'preview')<button type="button" class="btn" wire:click="select({{ $i->id }})">Open</button>@endif</td></tr>
                @empty
                    <tr><td colspan="9" class="td text-center text-slate-500">No files yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
