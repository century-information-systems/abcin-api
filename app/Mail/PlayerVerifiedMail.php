<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Player;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent when PlayerService::verify() activates a player and mints their player code. */
class PlayerVerifiedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Player $player) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your ABCIN player ID is ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.player-verified',
            with: [
                'name' => $this->player->name,
                'playerCode' => $this->player->player_code,
            ],
        );
    }
}
