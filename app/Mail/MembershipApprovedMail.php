<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Membership;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to a player when ApprovalService::approveMembership() accepts them into a club. */
class MembershipApprovedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Membership $membership) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your ABCIN club membership has been approved',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.membership-approved',
            with: [
                'playerName' => $this->membership->player?->name,
                'clubName' => $this->membership->club?->name,
                'type' => $this->membership->type->value,
            ],
        );
    }
}
