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
        return new Envelope(subject: 'Please review and '.($this->assignment->requires_signature ? 'sign' : 'accept').': '.$this->assignment->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.document-assigned', with: [
            'loginUrl' => route('my-documents.review', $this->assignment),
            'company' => $this->employee->company?->name ?? config('app.name'),
        ]);
    }

    public function attachments(): array
    {
        [$bytes, $name] = $this->documents->fileFor($this->assignment, $this->employee);

        $attachments = [Attachment::fromData(fn () => $bytes, $name)];

        // Supplemental file HR attached to the template (e.g. a benefits summary).
        $template = $this->assignment->template;
        if ($template?->attachment_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($template->attachment_path)) {
            $attachments[] = Attachment::fromStorageDisk('local', $template->attachment_path)->as($template->attachment_name);
        }

        return $attachments;
    }
}
