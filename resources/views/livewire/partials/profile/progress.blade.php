{{-- Onboarding progress strip: one compact row, one small bar per step, sticky under the top bar. Needs: $employee. --}}
@php
    $sections = $employee->sectionProgress();
    $steps = $employee->onboardingSteps();
    $items = [
        ['label' => \App\Support\Ui::t('progress', 'Account'), 'percent' => ($steps['Activate account'] ?? false) ? 100 : 0, 'tip' => ($steps['Activate account'] ?? false) ? 'Account activated' : 'No login yet'],
    ];
    foreach (['personal' => \App\Support\Ui::t('progress', 'Personal'), 'education' => \App\Support\Ui::t('progress', 'Education'), 'employment' => \App\Support\Ui::t('progress', 'Employment'), 'documents' => \App\Support\Ui::t('progress', 'Documents'), 'hr_documents' => \App\Support\Ui::t('progress', 'HR docs')] as $key => $short) {
        if (isset($sections[$key])) {
            $items[] = ['label' => $short, 'percent' => $sections[$key]['percent'], 'tip' => $sections[$key]['note'] ?? ($sections[$key]['done'].' of '.$sections[$key]['total'].' required filled')];
        }
    }
    $items[] = ['label' => \App\Support\Ui::t('progress', 'Submitted'), 'percent' => ($steps['Submit profile'] ?? false) ? 100 : 0, 'tip' => ($steps['Submit profile'] ?? false) ? 'Profile submitted' : 'Not submitted yet'];
    if (array_key_exists('Fix rejected profile changes', $steps)) {
        $items[] = ['label' => \App\Support\Ui::t('progress', 'Fixes'), 'percent' => 0, 'tip' => 'Fix or decide on rejected changes'];
    }
@endphp
<nav aria-label="{{ \App\Support\Ui::t('progress', 'Onboarding progress') }}" class="sticky top-[3.7rem] z-10 -mx-1 mb-4 rounded-xl border border-slate-200 bg-white/95 px-3 py-2 shadow-sm backdrop-blur">
    <ul class="flex items-stretch gap-3 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach ($items as $it)
            @php $full = $it['percent'] >= 100; @endphp
            <li class="min-w-[4.75rem] flex-1" title="{{ $it['tip'] }}">
                <div class="mb-1 flex items-center justify-between gap-1 text-[11px] leading-none">
                    <span class="truncate font-medium {{ $full ? 'text-slate-900' : 'text-slate-600' }}">{{ $it['label'] }}</span>
                    @if ($full)
                        <svg class="h-3.5 w-3.5 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor" aria-label="Complete"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 011.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                    @else
                        <span class="shrink-0 font-semibold text-slate-500">{{ $it['percent'] }}%</span>
                    @endif
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-label="{{ $it['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $it['percent'] }}">
                    <div class="h-full rounded-full {{ $full ? 'bg-emerald-500' : 'bg-[var(--brand)]' }}" style="width: {{ $it['percent'] }}%"></div>
                </div>
            </li>
        @endforeach
        <li class="hidden shrink-0 self-center border-l border-slate-200 pl-3 text-[11px] leading-tight text-slate-500 lg:block">{{ \App\Support\Ui::t('progress', 'Due') }}<br><span class="font-semibold text-slate-700">{{ $employee->deadline()->format('j M Y') }}</span></li>
    </ul>
</nav>
