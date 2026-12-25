<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BusinessInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $businessName,
        public readonly string $roleName,
        public readonly string $inviterName,
        public readonly string $acceptUrl,
        public readonly string $expiresAtLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're invited to join {$this->businessName} on StockPilot",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.business-invitation',
            with: [
                'businessName' => $this->businessName,
                'roleName' => $this->roleName,
                'inviterName' => $this->inviterName,
                'acceptUrl' => $this->acceptUrl,
                'expiresAtLabel' => $this->expiresAtLabel,
            ],
        );
    }
}