<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Club;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to a club's login address when ClubService::approve() activates it. */
class ClubApprovedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Club $club) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->club->name} is now an active ABCIN club",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.club-approved',
            with: [
                'name' => $this->club->name,
                'clubCode' => $this->club->club_code,
            ],
        );
    }
}
