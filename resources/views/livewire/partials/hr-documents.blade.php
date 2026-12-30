{{-- HR Documents tab of an employee profile: onboarding paperwork and later letters (promotions, salary revisions). --}}
@if (session('status'))<div class="mb-3 rounded-md border border-green-200 bg-green-50 px-4 py-2 text-sm text-green-800">{{ session('status') }}</div>@endif

<section class="card p-0">
    <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-4">
        <div>
            <h3 class="font-semibold text-slate-900">Assigned HR Documents ({{ $docCounts['all'] }})</h3>
            <p class="text-sm text-slate-500">{{ $isOwner ? 'Review, comment, and digitally sign documents assigned by HR during onboarding or employment.' : 'Documents HR has sent to this employee and where each one stands.' }}</p>
        </div>
        <div class="inline-flex overflow-hidden rounded-lg border border-slate-200 text-sm" role="tablist" aria-label="Filter documents">
            @foreach ($docFilters as $key => $label)
                <button type="button" role="tab" wire:click="$set('docFilter', '{{ $key }}')" aria-selected="{{ $docFilter === $key ? 'true' : 'false' }}"
                        @class(['border-l border-slate-200 px-3 py-1.5 first:border-l-0', 'bg-blue-50 font-medium text-brand' => $docFilter === $key, 'text-slate-600 hover:bg-slate-50' => $docFilter !== $key])>
                    {{ $label }} ({{ $docCounts[$key] }})
                </button>
            @endforeach
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="table-stack min-w-full divide-y divide-slate-200 border-t border-slate-200">
            <thead class="bg-slate-50"><tr>
                <th class="th">Document Title</th><th class="th">Category</th><th class="th">Assigned On</th>
                <th class="th">{{ $hasCareer ? 'Effective / Due Date' : 'Due Date' }}</th><th class="th">Status</th><th class="th text-right">Action</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($documents as $doc)
                    @php
                        $state = $doc->state();
                        $isNew = $isOwner && ! $doc->viewed_at && $doc->needsAction();
                        $effective = $doc->values['effective_date'] ?? null;
                    @endphp
                    <tr wire:key="hd-{{ $doc->id }}" @class(['bg-blue-50/40' => $isNew])>
                        <td class="td stack-title">
                            <div class="flex items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                                @if (! $mayOpenDocs)<span class="font-medium text-slate-900">{{ $doc->title }} (v{{ $doc->version }})</span>@else<a href="{{ in_array($state, ['draft', 'scheduled'], true) ? route('documents.assign', ['draft' => $doc->id]) : route('my-documents.review', $doc) }}" wire:navigate @class(['font-medium hover:underline', 'text-brand' => $doc->needsAction(), 'text-slate-900' => ! $doc->needsAction()])>{{ $doc->title }} (v{{ $doc->version }})</a>@endif
                                @if ($isNew)<span class="pill bg-blue-50 text-blue-700 ring-blue-200">NEW</span>@endif
                            </div>
                        </td>
                        <td class="td" data-label="Category"><span class="pill bg-slate-50 text-slate-600 ring-slate-200">{{ $doc->category() }}</span></td>
                        <td class="td whitespace-nowrap" data-label="Assigned">{{ $doc->assigned_at->format('j M Y') }}</td>
                        <td class="td whitespace-nowrap" data-label="{{ $hasCareer ? 'Effective / Due' : 'Due' }}">
                            @if ($state === 'completed')
                                {{ $doc->requires_signature ? 'Signed' : 'Accepted' }} {{ $doc->accepted_at->format('j M Y') }}
                            @elseif ($state === 'scheduled')
                                <span class="text-slate-500">{{ $doc->waitingFor() === 'login' ? 'After portal invite' : 'After profile check' }}</span>
                            @elseif ($doc->due_at)
                                <span @class(['font-medium text-red-600' => $state === 'overdue'])>Due: {{ $doc->due_at->format('j M Y') }}</span>
                            @else
                                —
                            @endif
                            @if ($effective && $state !== 'completed')
                                <span class="block text-xs text-slate-500">Effective {{ app(\App\Services\DocumentService::class)->display('effective_date', $effective) }}</span>
                            @endif
                        </td>
                        <td class="td" data-label="Status">
                            <span class="pill {{ $doc->stateClasses() }}">{{ $isOwner ? $doc->employeeLabel() : $doc->stateLabel() }}</span>
                            @if ($state === 'completed')<span class="mt-0.5 block text-xs text-slate-500">{{ $doc->accepted_at->format('j M Y') }}</span>@endif
                        </td>
                        <td class="td stack-actions">
                            <div class="flex items-center justify-end gap-2">
                                @if (! $mayOpenDocs)
                                    <span class="text-xs text-slate-400">Restricted</span>
                                @elseif ($state === 'scheduled')
                                    @if ($doc->waitingFor() === 'login')
                                        <span class="text-xs text-slate-500">Sends when invited to the portal</span>
                                    @else
                                        <span class="hidden text-xs text-slate-500 xl:inline">Sends when the profile is checked</span>
                                        <a href="{{ route('documents.assign', ['draft' => $doc->id]) }}" wire:navigate class="btn whitespace-nowrap">Send now</a>
                                    @endif
                                @elseif ($state === 'draft')
                                    <a href="{{ route('documents.assign', ['draft' => $doc->id]) }}" wire:navigate class="btn-primary whitespace-nowrap">Continue &amp; send</a>
                                @elseif ($isOwner && $doc->needsAction())
                                    <a href="{{ route('my-documents.review', $doc) }}" wire:navigate class="btn-primary whitespace-nowrap">Review &amp; {{ $doc->verb() }}</a>
                                @else
                                    <a href="{{ route('my-documents.review', $doc) }}" wire:navigate class="btn">View</a>
                                    <a href="{{ route('employee-documents.download', $doc) }}" class="btn whitespace-nowrap">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v11m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                                        Download PDF
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td stack-title py-10 text-center text-slate-500">{{ $docCounts['all'] ? 'Nothing in this filter.' : 'No HR documents assigned yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
