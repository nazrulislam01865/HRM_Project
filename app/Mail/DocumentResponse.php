<?php

namespace App\Mail;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** HR's answer to an employee's clarification request or decline. */
class DocumentResponse extends Mailable
{
    public function __construct(
        public EmployeeDocument $assignment,
        public Employee $employee,
        public string $kind,   // reply | revised | withdrawn
        public string $text,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->kind) {
            'revised' => 'Updated document to review: '.$this->assignment->title,
            'withdrawn' => 'Document withdrawn: '.$this->assignment->title,
            default => 'HR replied about: '.$this->assignment->title,
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.document-response', with: [
            'url' => route('my-documents.review', $this->assignment),
            'company' => $this->employee->company?->name ?? config('app.name'),
        ]);
    }
}
