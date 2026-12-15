{{-- Work details: set by HR, so shown locked on both pages. Needs: $workDetails. --}}
<section class="card mb-4">
    <div class="mb-1 flex items-center gap-2 border-b border-slate-100 pb-3">
        <h3 class="font-semibold text-slate-900">Work details</h3>
        <span class="badge bg-slate-100 text-slate-600">Managed by HR</span>
    </div>
    <dl class="divide-y divide-slate-100 text-sm">
        @foreach ($workDetails as $label => $value)
            <div class="grid gap-1 py-2.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:gap-4">
                <dt class="font-medium text-slate-600">{{ $label }}</dt>
                <dd class="flex flex-wrap items-center gap-2 text-slate-900">{{ filled($value) ? $value : '—' }}
                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500 ring-1 ring-slate-200"><span aria-hidden="true">🔒</span> Locked</span>
                </dd>
            </div>
        @endforeach
    </dl>
</section>
