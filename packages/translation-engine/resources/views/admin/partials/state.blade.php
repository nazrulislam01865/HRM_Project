@php
  $labels = [
    'current' => 'Up to date',
    'outdated' => 'Outdated',
    'missing' => 'Missing',
    'pending' => 'Waiting for review',
    'queued' => 'Queued',
    'failed' => 'Failed',
  ];
@endphp
<span class="tr-state tr-state-{{ $state }}">{{ $labels[$state] ?? ucfirst($state) }}</span>
