<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** stats:report --email: the week's visit counts, sent to site.stats_email. */
class VisitStats extends Mailable
{
    use Queueable;

    public function __construct(public array $stats) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').': '.number_format($this->stats['views']).' page views last week');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.visit-stats', with: $this->stats);
    }
}
