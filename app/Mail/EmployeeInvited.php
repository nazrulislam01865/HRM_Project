<?php

namespace App\Mail;

use App\Models\Employee;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EmployeeInvited extends Mailable
{
    public function __construct(public Employee $employee, public string $temporaryPassword) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.config('app.name').' account is ready');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.employee-invited', with: [
            'loginUrl' => route('login'),
            'company' => $this->employee->company?->name ?? config('app.name'),
        ]);
    }
}
