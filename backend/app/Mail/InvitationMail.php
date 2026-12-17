<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvitationMail extends Mailable
{
    use Queueable;

    public function __construct(public Invitation $invite, public string $company, public string $inviter, public string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->inviter} invited you to {$this->company} on Mr. Arch");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invitation');
    }
}
