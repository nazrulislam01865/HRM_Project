<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\EmployeeDocument;
use App\Services\DocumentService;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/** An employee reads an HR document and signs (or accepts) it, or asks HR for clarification. */
class DocumentReview extends Component
{
    use WithFileUploads;

    public EmployeeDocument $document;

    public string $method = 'typed';

    public string $signatureName = '';

    public $signatureImage = null;

    public string $comment = '';

    public bool $confirm = false;

    #[\Livewire\Attributes\Url]
    public string $from = '';

    public function mount(EmployeeDocument $employeeDocument): void
    {
        abort_unless($employeeDocument->status === 'sent' || auth()->user()->can('tracking.view'), 404);
        $employee = $employeeDocument->employee;
        abort_unless($this->isOwner($employeeDocument) || auth()->user()->can('view', $employee) || auth()->user()->can('tracking.view'), 403);

        $this->document = $employeeDocument;
        if ($this->isOwner($employeeDocument) && ! $employeeDocument->viewed_at) {
            $employeeDocument->update(['viewed_at' => now()]);
        }
        $this->signatureName = $this->isOwner($employeeDocument) ? $employee->display_name : '';
    }

    private function isOwner(?EmployeeDocument $doc = null): bool
    {
        $doc ??= $this->document;

        return $doc->employee?->user_id !== null && $doc->employee->user_id === auth()->id();
    }

    private function signable(): bool
    {
        return $this->isOwner() && in_array($this->document->state(), ['pending', 'overdue', 'declined'], true);
    }

    public function accept()
    {
        abort_unless($this->signable(), 403);
        $doc = $this->document;
        $employee = $doc->employee;
        $names = array_filter([$employee->display_name, $employee->profile?->data['full_legal_name'] ?? null]);

        $rules = [
            'confirm' => ['accepted'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
        if ($doc->requires_signature) {
            $rules['method'] = ['required', Rule::in(['typed', 'upload'])];
            if ($this->method === 'typed') {
                $rules['signatureName'] = ['required', 'string', function ($attr, $value, $fail) use ($names) {
                    if (! in_array(mb_strtolower(trim($value)), array_map('mb_strtolower', $names), true)) {
                        $fail('Type your full name exactly as it appears on your profile.');
                    }
                }];
            } else {
                $rules['signatureImage'] = ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'];
            }
        }
        $this->validate($rules, [
            'confirm.accepted' => 'Confirm that you have read and accept the document.',
            'signatureImage.required' => 'Upload an image of your signature.',
        ]);

        $path = null;
        if ($doc->requires_signature && $this->method === 'upload') {
            $path = $this->signatureImage->store('signatures/'.$doc->company_id, 'local');
        }

        $doc->update([
            'accepted_at' => now(),
            'signature_name' => $doc->requires_signature && $this->method === 'typed' ? trim($this->signatureName) : $employee->display_name,
            'signature_method' => $doc->requires_signature ? $this->method : 'acknowledged',
            'signature_path' => $path,
            'employee_comment' => trim($this->comment) ?: $doc->employee_comment,
            'declined_at' => null,
        ]);
        AuditLog::record($doc->requires_signature ? 'Document signed' : 'Document acknowledged', 'Employee', $employee->employee_code.' '.$employee->display_name, ['document' => $doc->title.' v'.$doc->version]);
        app(DocumentService::class)->notifyHr($doc, $employee->display_name.' '.($doc->requires_signature ? 'signed' : 'accepted').': '.$doc->title,
            trim($this->comment) !== '' ? 'Comment: '.trim($this->comment) : 'Stored in their HR documents.');
        \App\Support\LineManager::inform($employee, 'tracking', $employee->display_name.' '.($doc->requires_signature ? 'signed' : 'accepted').': '.$doc->title,
            'Your team member completed this document.', route('documents.tracking', ['employee' => $employee->id]), 'tracking.update');

        session()->flash('status', "“{$doc->title}” ".($doc->requires_signature ? 'signed' : 'accepted').'. A signed copy is in your HR documents.');

        return $this->redirectRoute('employees.show', ['employee' => $employee->id, 'tab' => 'hrdocs'], navigate: true);
    }

    /** $type: clarification (a question) or decline (will not sign it as it stands). */
    public function decline(string $type = 'clarification')
    {
        abort_unless($this->signable() && $this->document->state() !== 'declined', 403);
        $type = $type === 'decline' ? 'decline' : 'clarification';
        $this->validate(['comment' => ['required', 'string', 'min:5', 'max:2000']], [
            'comment.required' => $type === 'decline' ? 'Tell HR why you decline, in the comments box.' : 'Write your question for HR in the comments box.',
        ]);

        $doc = $this->document;
        $text = trim($this->comment);
        $doc->update(['declined_at' => now(), 'response_type' => $type, 'employee_comment' => $text]);
        \App\Models\DocumentMessage::create(['employee_document_id' => $doc->id, 'user_id' => auth()->id(), 'author' => 'employee', 'kind' => $type, 'body' => $text]);
        AuditLog::record($type === 'decline' ? 'Document declined' : 'Document clarification requested', 'Employee', $doc->employee->employee_code.' '.$doc->employee->display_name, ['document' => $doc->title]);
        app(DocumentService::class)->notifyHr($doc, $doc->employee->display_name.($type === 'decline' ? ' declined: ' : ' asked about: ').$doc->title, $text, true);
        \App\Support\LineManager::inform($doc->employee, 'tracking', $doc->employee->display_name.($type === 'decline' ? ' declined: ' : ' asked HR about: ').$doc->title,
            'HR will reply, revise or withdraw it.', route('documents.tracking', ['employee' => $doc->employee_id]), 'tracking.update');
        $this->comment = '';

        session()->flash('status', $type === 'decline' ? 'HR was told you decline this document. They will reply, revise or withdraw it.' : 'Your question was sent to HR. You will be notified when they reply.');

        return $this->redirectRoute('employees.show', ['employee' => $doc->employee_id, 'tab' => 'hrdocs'], navigate: true);
    }

    public function render()
    {
        $doc = $this->document->fresh(['employee.company', 'employee.profile', 'assigner', 'template', 'messages.user']);

        return view('livewire.document-review', [
            'doc' => $doc,
            'employee' => $doc->employee,
            'isOwner' => $this->isOwner(),
            'back' => \App\Support\BackLink::for($this->from, ['employee' => $doc->employee_id])
                ?? (! $this->isOwner() && auth()->user()->can('tracking.view')
                    ? ['Back to Tracking', route('documents.tracking', ['employee' => $doc->employee_id])]
                    : ['Back to HR Documents', route('employees.show', ['employee' => $doc->employee_id, 'tab' => 'hrdocs'])]),
            'canSign' => $this->signable(),
            'body' => $doc->source === 'text' ? app(DocumentService::class)->bodyHtml($doc->content, $doc->is_html) : null,
            'imagePreview' => $this->method === 'upload' && $this->signatureImage && ! $this->getErrorBag()->has('signatureImage')
                ? rescue(fn () => $this->signatureImage->temporaryUrl(), null, false) : null,
        ]);
    }
}
