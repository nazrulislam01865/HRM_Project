{{-- One assignment row on the tracking screen. $nested = shown under an employee group. --}}
@php $state = $doc->state(); $mayOpen = $doc->employee && \App\Support\Access::seesHrDocuments(auth()->user(), $doc->employee); @endphp
<tr wire:key="doc-{{ $doc->id }}" @class(['border-t border-slate-100 hover:bg-slate-50/60', 'max-md:bg-slate-50/60 max-md:pl-6' => $nested])>
    <td class="td stack-title">
        <div @class(['flex items-center gap-2', 'md:pl-11' => $nested])>
            @if ($nested)<span class="hidden h-px w-3 bg-slate-300 md:block" aria-hidden="true"></span>@endif
            <div class="min-w-0">
                <p class="font-medium text-slate-900 md:truncate" title="{{ $doc->title }}">{{ $doc->title }} <span class="font-normal text-slate-400">v{{ $doc->version }}</span></p>
                @unless ($nested)
                    <p class="truncate text-xs text-slate-500">{{ collect([$doc->employee?->display_name, $doc->employee?->employee_code, $doc->employee?->department?->name])->filter()->implode(' • ') }}</p>
                @endunless
            </div>
        </div>
    </td>
    <td class="td whitespace-nowrap" data-label="Assigned">{{ $doc->assigned_at?->format('j M Y') }}</td>
    @php $deadline = $doc->employee?->deadline(); @endphp
    <td data-label="Deadline" @class(['td whitespace-nowrap', 'font-medium text-red-600' => in_array($state, ['pending', 'overdue', 'declined'], true) && $deadline?->isPast()])>
        <div>{{ $deadline?->format('j M Y') ?? '—' }}
        @if ($doc->due_at && ! $doc->due_at->isSameDay($deadline))<p class="text-xs font-normal text-slate-400">Doc due {{ $doc->due_at->format('j M Y') }}</p>@endif</div>
    </td>
    <td class="td" data-label="Status">
        <div class="flex flex-col items-end md:items-start">
        <span class="pill {{ $doc->stateClasses() }}">{{ $doc->stateLabel() }}</span>
        @php $last = $doc->messages->last(); @endphp
        @if ($last)
            @if ($last->author === 'hr')
                <span class="pill mt-1 bg-blue-50 text-blue-700 ring-blue-200">{{ ['revised' => 'HR revised', 'withdrawn' => 'HR withdrew'][$last->kind] ?? 'HR replied' }} · {{ $last->created_at->format('j M') }}</span>
            @endif
            <button type="button" wire:click="toggleThread({{ $doc->id }})" aria-expanded="{{ in_array($doc->id, $threads, true) ? 'true' : 'false' }}"
                    class="mt-1 block text-left text-xs text-[var(--brand)] hover:underline">
                {{ in_array($doc->id, $threads, true) ? 'Hide' : 'Show' }} conversation ({{ $doc->messages->count() }})
            </button>
        @endif
        </div>
    </td>
    <td class="td text-xs text-slate-600" data-label="Progress">{{ $progress($doc) }}</td>
    <td class="td stack-actions">
        <div class="flex items-center justify-end gap-1">
            @if ($state === 'declined')
                @can('tracking.update')<a href="{{ route('documents.respond', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn-primary whitespace-nowrap px-2.5 py-1 text-xs" title="Reply, revise or withdraw">Respond</a>@endcan
                @if ($mayOpen)<a href="{{ route('my-documents.review', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn px-2.5 py-1 text-xs">View</a>@endif
            @elseif (in_array($state, ['pending', 'overdue'], true))
                @can('tracking.update')<button type="button" wire:click="remind({{ $doc->id }})" class="btn whitespace-nowrap px-2.5 py-1 text-xs">Remind</button>@endcan
                @if ($state === 'overdue')
                    @can('tracking.update')<button type="button" wire:click="extend({{ $doc->id }})" class="btn px-2.5 py-1 text-xs" title="Move the deadline 7 days later">Extend</button>@else @if ($mayOpen)<a href="{{ route('my-documents.review', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn px-2.5 py-1 text-xs">View</a>@endif @endcan
                @else
                    @if ($mayOpen)<a href="{{ route('my-documents.review', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn px-2.5 py-1 text-xs">View</a>@endif
                @endif
            @elseif ($state === 'completed')
                @if ($mayOpen)<a href="{{ route('employee-documents.download', $doc) }}" class="btn whitespace-nowrap px-2.5 py-1 text-xs">Download PDF</a>@endif
                @if ($mayOpen)<a href="{{ route('my-documents.review', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate class="btn px-2.5 py-1 text-xs">View</a>@endif
            @elseif ($state === 'scheduled' && $doc->waitingFor() === 'login')
                <a href="{{ route('employees.show', $doc->employee_id) }}" wire:navigate class="btn whitespace-nowrap px-2.5 py-1 text-xs" title="Invite them to the portal from their profile">Invite employee</a>
            @elseif ($state === 'scheduled')
                @can('assign.create')<a href="{{ route('documents.assign', ['draft' => $doc->id]) }}" wire:navigate data-loading-toast="Loading…" class="btn whitespace-nowrap px-2.5 py-1 text-xs" title="Fill in the missing details yourself and send it now">Send now</a>@endcan
            @elseif ($state === 'draft')
                @can('assign.create')<a href="{{ route('documents.assign', ['draft' => $doc->id]) }}" wire:navigate data-loading-toast="Loading draft…" class="btn-primary whitespace-nowrap px-2.5 py-1 text-xs">Continue &amp; send</a>@endcan
            @endif
            <x-actions-menu :label="'More actions for '.$doc->title">
                @if (in_array($state, ['pending', 'overdue', 'declined'], true))
                    @if ($mayOpen)<a href="{{ route('my-documents.review', ['employeeDocument' => $doc, 'from' => 'tracking']) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">View document</a>@endif
                    @can('tracking.update')<button type="button" role="menuitem" tabindex="-1" class="menu-item" wire:click="extend({{ $doc->id }})">Extend deadline 7 days</button>@endcan
                    @if ($mayOpen)<a href="{{ route('employee-documents.download', $doc) }}" role="menuitem" tabindex="-1" class="menu-item">Download PDF</a>@endif
                    @if (in_array($state, ['pending', 'overdue'], true))
                        @can('tracking.update')<button type="button" role="menuitem" tabindex="-1" class="menu-item" wire:click="moveToDraft({{ $doc->id }})" wire:confirm="Move “{{ $doc->title }}” back to Drafts? The employee is told it is being updated and won't see it until you send it again.">Move to draft</button>@endcan
                    @endif
                    @can('tracking.update')<button type="button" role="menuitem" tabindex="-1" class="menu-item text-red-600" wire:click="revoke({{ $doc->id }})" wire:confirm="Revoke “{{ $doc->title }}”? The employee will no longer see it.">Revoke</button>@endcan
                @elseif ($state === 'completed')
                    <a href="{{ route('employees.show', ['employee' => $doc->employee_id, 'tab' => 'hrdocs', 'from' => 'tracking']) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">Open employee record</a>
                @else
                    @if ($state === 'revoked' && $doc->hr_document_id)
                        @can('assign.create')<a href="{{ route('documents.assign', ['template' => $doc->hr_document_id, 'employee' => $doc->employee_id]) }}" wire:navigate role="menuitem" tabindex="-1" class="menu-item">Assign again</a>@endcan
                    @endif
                    @can('tracking.delete')<button type="button" role="menuitem" tabindex="-1" class="menu-item text-red-600" wire:click="deleteDraft({{ $doc->id }})" wire:confirm="Remove this {{ $state }} assignment?">Remove</button>@endcan
                @endif
            </x-actions-menu>
        </div>
    </td>
</tr>
@if ($doc->messages->isNotEmpty() && in_array($doc->id, $threads, true))
    <tr wire:key="thread-{{ $doc->id }}" class="bg-slate-50/70">
        <td colspan="6" @class(['td stack-title px-5 py-3', 'md:pl-16' => $nested])>
            @include('livewire.partials.document-thread', ['messages' => $doc->messages, 'viewerIsHr' => true])
        </td>
    </tr>
@endif