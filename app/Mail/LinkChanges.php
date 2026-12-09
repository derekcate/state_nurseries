<?php

namespace App\Mail;

use App\Models\LinkCheck;
use App\Models\Nursery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** links:check's summary of what changed, sent to site.links_notify_email. */
class LinkChanges extends Mailable
{
    use Queueable;

    /** @param  list<array{nursery: Nursery, kind: string, check: LinkCheck, change: string}>  $changes */
    public function __construct(public array $changes) {}

    public function envelope(): Envelope
    {
        $count = count($this->changes);

        return new Envelope(subject: config('app.name').": $count nursery link".($count === 1 ? '' : 's').' changed');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.link-changes');
    }
}
