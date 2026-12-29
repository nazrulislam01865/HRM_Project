{{-- Confirmation window for archive and delete. Needs App\Livewire\Concerns\RemovesEmployees and its removalData(). --}}
@if ($removing !== '' && $removalEmployee)
    <x-modal :title="$removing === 'delete' ? 'Delete employee' : 'Archive employee'" :subtitle="$removalEmployee->employee_code.' · '.$removalEmployee->display_name" close="cancelRemoval" size="max-w-lg" wire:key="removal-modal">
        <div class="space-y-3 px-4 py-4 text-sm text-slate-700 sm:px-6">
            @if ($removing === 'delete')
                <p class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-red-800">This cannot be undone. To keep the record, archive the employee instead.</p>
                <p>Their profile, documents, signatures, leave records, uploaded files and login are removed for good. The audit log keeps its history.</p>
            @else
                <p>They leave the directory and every picker, and can no longer sign in. Nothing is deleted, and you can restore them at any time.</p>
            @endif
            @if ($removalReports)
                <p class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-amber-900"><strong>{{ $removalReports }}</strong> <span>employee(s) report to this person. Give them a new manager in Reporting line setup.</span></p>
            @endif
            @if ($removing === 'delete')
                <div>
                    <label class="label" for="remove-code"><span>Type the employee ID to confirm:</span> <strong>{{ $removalEmployee->employee_code }}</strong></label>
                    <input id="remove-code" wire:model="removeCode" wire:keydown.enter="deleteEmployee" autocomplete="off" class="input">
                    @error('removeCode')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 px-4 py-3 sm:px-6">
            <button type="button" wire:click="cancelRemoval" class="btn">Cancel</button>
            @if ($removing === 'delete')
                <button type="button" wire:click="deleteEmployee" wire:loading.attr="disabled" wire:target="deleteEmployee" class="inline-flex items-center rounded-md bg-red-600 px-3 py-2 text-sm font-medium text-white hover:bg-red-700">Delete permanently</button>
            @else
                <button type="button" wire:click="archiveEmployee" wire:loading.attr="disabled" wire:target="archiveEmployee" class="btn-primary">Archive</button>
            @endif
        </div>
    </x-modal>
@endif
