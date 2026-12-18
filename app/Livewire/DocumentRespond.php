<?php

namespace App\Livewire;

use App\Models\EmployeeDocument;
use App\Services\DocumentService;
use App\Support\BackLink;
use Livewire\Attributes\Url;
use Livewire\Component;

/** HR answers an employee who asked a question about, or declined, an assigned document. */
class DocumentRespond extends Component
{
    public EmployeeDocument $document;

    /** reply | revised | withdrawn */
    public string $action = 'reply';

    public string $note = '';

    /** Revised wording (HTML from the editor). */
    public ?string $wording = null;

    #[Url(except: '')]
    public string $from = '';

    public function mount(EmployeeDocument $employeeDocument): void
    {
        abort_unless($employeeDocument->status === 'sent' && $employeeDocument->declined_at && ! $employeeDocument->accepted_at, 404);
        $this->document = $employeeDocument;
        $this->wording = $employeeDocument->source === 'text'
            ? (string) app(DocumentService::class)->bodyHtml((string) $employeeDocument->content, (bool) $employeeDocument->is_html)
            : null;
    }

    #[\App\Support\RequiresPermission('tracking.update')]
    public function submit()
    {
        $doc = $this->document->fresh();
        abort_unless($doc->status === 'sent' && $doc->declined_at && ! $doc->accepted_at, 409);

        $rules = ['action' => ['required', 'in:reply,revised,withdrawn'], 'note' => ['nullable', 'string', 'max:3000']];
        if ($this->action === 'reply' || $this->action === 'withdrawn') {
            $rules['note'] = ['required', 'string', 'min:3', 'max:3000'];
        }
        if ($this->action === 'revised') {
            abort_unless($doc->source === 'text', 422);
            $rules['wording'] = ['required', 'string'];
        }
        $this->validate($rules, [
            'note.required' => $this->action === 'withdrawn' ? 'Tell the employee why it is withdrawn.' : 'Write your reply to the employee.',
            'wording.required' => 'The document cannot be empty.',
        ]);

        $mailed = app(DocumentService::class)->respond($doc, $this->action, $this->note, $this->action === 'revised' ? $this->wording : null);
        $name = $doc->employee->display_name;
        session()->flash('status', match ($this->action) {
            'withdrawn' => "“{$doc->title}” was withdrawn. {$name} was told.",
            'revised' => "The revised document was sent to {$name} for review.",
            default => "Your reply was sent to {$name}. The document is open for signing again.",
        }.($mailed ? '' : ' (The email could not be sent; they will see it in their notifications.)'));

        return $this->redirectRoute('documents.tracking', ['employee' => $doc->employee_id], navigate: true);
    }

    public function render()
    {
        $doc = $this->document->fresh(['employee.position', 'employee.department', 'messages.user', 'assigner']);

        return view('livewire.document-respond', [
            'doc' => $doc,
            'employee' => $doc->employee,
            'back' => BackLink::for($this->from, ['employee' => $doc->employee_id])
                ?? ['Back to Tracking', route('documents.tracking', ['employee' => $doc->employee_id])],
        ]);
    }
}
