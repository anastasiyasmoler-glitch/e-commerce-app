<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderPaymentFailedMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public array $payload) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment could not be completed',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-payment-failed',
            text: 'emails.text.order-payment-failed',
        );
    }
}
