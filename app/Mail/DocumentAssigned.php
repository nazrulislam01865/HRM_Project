<?php

namespace App\Mail;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Services\DocumentService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DocumentAssigned extends Mailable
{
    public function __construct(
        public EmployeeDocument $assignment,
        public Employee $employee,
        private DocumentService $documents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Please review and sign: '.$this->assignment->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.document-assigned', with: [
            'loginUrl' => route('login'),
            'company' => $this->employee->company?->name ?? config('app.name'),
        ]);
    }

    public function attachments(): array
    {
        [$bytes, $name] = $this->documents->fileFor($this->assignment, $this->employee);

        return [Attachment::fromData(fn () => $bytes, $name)];
    }
}
