<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Alerte envoyée par e-mail (choisie par l'utilisateur dans son profil).
 */
class AlertMail extends Mailable
{
    public function __construct(
        public string $toName,
        public string $alertTitle,
        public string $alertBody,
        public ?string $link = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->alertTitle . ' — BankApp');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.alert', text: 'mail.alert-text');
    }
}
