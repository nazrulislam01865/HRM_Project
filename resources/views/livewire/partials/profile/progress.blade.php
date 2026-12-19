{{-- Onboarding progress card. Needs: $employee, $steps, $percent. Each section has its own bar, measured from what is saved. --}}
@php $sections = $employee->sectionProgress(); @endphp
<section class="card mt-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h3 class="font-semibold text-slate-900">Onboarding progress</h3>
        <p class="text-sm text-slate-600">{{ $percent }}% complete · {{ count(array_filter($steps)) }} of {{ count($steps) }} steps · Due {{ $employee->deadline()->format('j M Y') }}</p>
    </div>
    <progress class="progress mb-4 mt-2" value="{{ $percent }}" max="100" aria-label="Overall onboarding progress">{{ $percent }}%</progress>

    <ul class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($sections as $key => $s)
            @php $full = $s['total'] > 0 && $s['done'] >= $s['total']; @endphp
            <li>
                <div class="mb-1 flex items-center justify-between gap-2 text-sm">
                    <span class="flex min-w-0 items-center gap-1.5 font-medium {{ $full ? 'text-slate-900' : 'text-slate-700' }}">
                        @if ($full)
                            <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
                        @endif
                        <span class="truncate">{{ $s['label'] }}</span>
                    </span>
                    <span class="shrink-0 text-xs font-semibold {{ $full ? 'text-emerald-700' : 'text-slate-600' }}">{{ $s['percent'] }}%</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-label="{{ $s['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $s['percent'] }}">
                    <div class="h-full rounded-full {{ $full ? 'bg-emerald-500' : 'bg-[var(--brand)]' }}" style="width: {{ $s['percent'] }}%"></div>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $s['note'] ?? ($full ? 'Complete' : $s['done'].' of '.$s['total'].' required filled') }}
                </p>
            </li>
        @endforeach
    </ul>

    @php $other = collect($steps)->except(['Personal Information', 'Education', 'Employment History', 'Documents', 'Accept HR documents']); @endphp
    @if ($other->isNotEmpty())
        <ul class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3 text-xs">
            @foreach ($other as $label => $done)
                <li class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 {{ $done ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                    <span class="h-1.5 w-1.5 rounded-full {{ $done ? 'bg-emerald-500' : 'bg-slate-400' }}" aria-hidden="true"></span>
                    {{ $label }}{{ $done ? '' : ' – not yet' }}
                </li>
            @endforeach
        </ul>
    @endif
</section>
