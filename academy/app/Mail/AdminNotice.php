<?php

namespace App\Mail;

use App\Support\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Simple RTL email used for admin notifications and the "send test email" button. */
class AdminNotice extends Mailable
{
    /** @param array<string, string> $lines */
    public function __construct(public string $title, public array $lines = [], public ?string $url = null, public ?string $intro = null) {}

    public function envelope(): Envelope
    {
        $reply = trim((string) Settings::get('mail_reply_to'));

        return new Envelope(
            subject: $this->title.' — '.Settings::siteName(),
            replyTo: filter_var($reply, FILTER_VALIDATE_EMAIL) ? [new Address($reply)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admin-notice');
    }
}
