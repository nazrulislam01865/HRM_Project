{{-- Profile tab bar. Needs: $tab, $docCounts, optional $profile + $mode for the saved ticks. --}}
@php
    $tabList = ['personal' => 'Personal Information', 'education' => 'Education', 'employment' => 'Employment History', 'documents' => 'Documents', 'history' => 'Profile Change History', 'hrdocs' => 'HR Documents ('.$docCounts['all'].')'];
    if (isset($employee) && ! $employee->receivesHrDocuments()) {
        unset($tabList['hrdocs']);
    }
@endphp
<div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" role="tablist">
    @foreach ($tabList as $key => $label)
        <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')" @class(['tab whitespace-nowrap px-4', 'tab-active' => $tab === $key])>
            {{ $label }}
            @if (($mode ?? 'view') === 'edit' && isset(\App\Models\EmployeeProfile::SECTIONS[$key]) && $profile?->isSectionSaved($key))
                <span class="ml-0.5 text-emerald-600" title="Saved">✔</span>
            @endif
        </button>
    @endforeach
</div>
