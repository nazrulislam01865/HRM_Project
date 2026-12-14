<div>
    <x-page-header title="Import preview and results" subtitle="Bring in many employees at once from a CSV file. You see every error before anything is saved." :crumbs="['Reporting & Admin', 'Import preview and results']" />

    @if (session('status'))<div class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>@endif

    <section class="card mb-4">
        <h2 class="mb-1 font-semibold">1. Upload a CSV</h2>
        <p class="mb-3 text-sm text-slate-600">Columns: {{ implode(', ', \App\Livewire\Imports::COLUMNS) }}. Department and position names must already exist in Master Data. Dates use YYYY-MM-DD. Up to 500 rows, 2 MB.</p>
        <div class="flex flex-wrap items-center gap-3">
            <input type="file" wire:model="file" accept=".csv,text/csv" class="text-sm">
            <button wire:click="upload" wire:loading.attr="disabled" class="btn-primary">Check file</button>
            <button wire:click="template" class="btn">Download template</button>
        </div>
        @error('file') <p class="error">{{ $message }}</p> @enderror
    </section>

    @if ($batch)
        <section class="card mb-4 overflow-x-auto p-0">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <div>
                    <h2 class="font-semibold">2. Preview — {{ $batch->file_name }}</h2>
                    <p class="text-sm text-slate-600"><span class="text-green-700">{{ $batch->valid_rows }} valid</span> · <span class="{{ $batch->error_rows ? 'text-red-700' : '' }}">{{ $batch->error_rows }} with errors</span> · Status: {{ ucfirst($batch->status) }}</p>
                </div>
                @if ($batch->status === 'preview')
                    <div class="flex gap-2">
                        <button wire:click="confirm({{ $batch->id }})" wire:confirm="Import {{ $batch->valid_rows }} valid employee(s)? Rows with errors will be skipped." @disabled($batch->valid_rows === 0) class="btn-primary">Import {{ $batch->valid_rows }} valid row(s)</button>
                        <button wire:click="cancel({{ $batch->id }})" class="btn">Cancel</button>
                    </div>
                @endif
            </div>
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">#</th><th class="th">Name</th><th class="th">Email</th><th class="th">Department / position</th><th class="th">Result</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($batch->rows as $i => $row)
                        <tr wire:key="row-{{ $i }}">
                            <td class="td">{{ $i + 2 }}</td>
                            <td class="td">{{ $row['data']['name'] }}</td>
                            <td class="td">{{ $row['data']['work_email'] }}</td>
                            <td class="td">{{ $row['data']['department'] }} / {{ $row['data']['position'] }}</td>
                            <td class="td">@if ($row['errors'])<ul class="list-disc pl-4 text-xs text-red-700">@foreach ($row['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>@else<span class="badge bg-green-100 text-green-700">Valid</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="card overflow-x-auto p-0">
        <h2 class="px-4 py-3 font-semibold">Recent imports</h2>
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50"><tr><th class="th">Batch</th><th class="th">File</th><th class="th">Valid rows</th><th class="th">Errors</th><th class="th">Status</th><th class="th">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($batches as $b)
                    <tr wire:key="batch-{{ $b->id }}">
                        <td class="td">IMP-{{ str_pad($b->id, 3, '0', STR_PAD_LEFT) }}</td><td class="td">{{ $b->file_name }}</td>
                        <td class="td">{{ $b->valid_rows }}</td><td class="td">{{ $b->error_rows }}</td>
                        <td class="td"><span @class(['badge', 'bg-green-100 text-green-700' => $b->status === 'completed', 'bg-amber-100 text-amber-700' => $b->status === 'preview', 'bg-slate-200 text-slate-600' => $b->status === 'cancelled'])>{{ $b->status === 'preview' ? 'Validation required' : ucfirst($b->status) }}</span></td>
                        <td class="td"><button wire:click="select({{ $b->id }})" class="btn">View</button></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td py-6 text-center text-slate-500">No imports yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
