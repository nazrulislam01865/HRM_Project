<?php

namespace Itqan\ApiGateway\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Itqan\ApiGateway\ApiCallException;

/** Email to an API's owner about a serious problem (standard item 13). */
class ApiFailureAlert extends Mailable
{
    use Queueable;

    public function __construct(
        public string $integrationName,
        public string $category,
        public string $reason,
        public ?string $correlationId = null,
        public ?string $adminUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').': '.$this->integrationName.' needs attention ('.ApiCallException::label($this->category).')');
    }

    public function content(): Content
    {
        return new Content(view: 'api-gateway::emails.failure-alert', with: [
            'label' => ApiCallException::label($this->category),
            'adminUrl' => $this->adminUrl,
        ]);
    }
}
