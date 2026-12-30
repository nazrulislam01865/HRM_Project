{{-- One processed day: result, punches and the rules it was counted under. Needs $detail and $events. --}}
<x-modal :title="$detail->work_date->format('l, d M Y')" :subtitle="$heading ?? null" close="close" :scroll="true" wire:key="day-{{ $detail->id }}">
    <div class="space-y-5 px-4 py-4 text-sm sm:px-6">
        <div class="flex flex-wrap items-center gap-2">@include('livewire.attendance.badge', ['status' => $detail->status])@if ($detail->note)<span class="text-slate-600">{{ $detail->note }}</span>@endif</div>
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div><dt class="text-slate-500">Check in</dt><dd class="font-semibold">{{ $detail->clock('check_in') ?: '–' }}</dd></div>
            <div><dt class="text-slate-500">Check out</dt><dd class="font-semibold">{{ $detail->clock('check_out') ?: '–' }}</dd></div>
            <div><dt class="text-slate-500">Break</dt><dd class="font-semibold">{{ $detail->break_minutes }} min</dd></div>
            <div><dt class="text-slate-500">Net work</dt><dd class="font-semibold">{{ $detail->hours() ?: '–' }}</dd></div>
            @if ($detail->late_minutes)<div><dt class="text-slate-500">Late by</dt><dd class="font-semibold">{{ $detail->late_minutes }} min</dd></div>@endif
            @if ($detail->early_minutes)<div><dt class="text-slate-500">Left early by</dt><dd class="font-semibold">{{ $detail->early_minutes }} min</dd></div>@endif
        </dl>
        <section><h3 class="mb-2 font-semibold text-slate-900">Punches</h3>
            @forelse ($events as $e)
                <p class="flex justify-between gap-3 border-t border-slate-100 py-1.5"><span>{{ \App\Models\AttendanceEvent::KINDS[$e->kind] }}</span><span class="tabular-nums text-slate-600">{{ $e->at->copy()->setTimezone($detail->timezone)->format('H:i:s') }} · <span>{{ $e->place() }}</span></span></p>
            @empty
                <p class="text-slate-500">No punches on this day.</p>
            @endforelse</section>
        @if ($detail->correction)
            <section><h3 class="mb-2 font-semibold text-slate-900">Approved correction</h3>
                <p><span>{{ \App\Models\AttendanceCorrection::TYPES[$detail->correction->type] }}</span> · {{ \App\Services\Attendance\Corrections::proposed($detail->correction) }}</p><p class="text-slate-600">{{ $detail->correction->reason }}</p></section>
        @endif
        <section><h3 class="mb-2 font-semibold text-slate-900">Counted under</h3>
            <p>{{ $detail->rules['shift'] }}, {{ $detail->rules['start'] }} to {{ $detail->rules['end'] }}</p>
            <p class="text-slate-600">@if ($detail->rules['policy']){{ $detail->rules['policy'] }} · @endif{{ $detail->rules['late_grace'] }} min late grace · {{ $detail->rules['early_grace'] }} min early grace</p></section>
    </div>
</x-modal>
