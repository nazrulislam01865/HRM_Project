<div class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-[16rem]"><label class="label" for="test-emp">Test an employee</label>
        <select id="test-emp" wire:model.live="testId" class="input"><option value="">Choose…</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->display_name }} ({{ $p->employee_code }})</option>@endforeach</select></div>
    @if ($tested)<p class="pb-2 text-sm text-slate-700" aria-live="polite">{{ $tested->display_name }} gets: <span class="font-semibold">{{ $matched?->name ?? 'no plan' }}</span></p>@endif
</div>
