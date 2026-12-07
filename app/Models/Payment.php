<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Three money flows share this one table: a Club paying its
 * registration/renewal fee to ABCIN (fixed, from config/payments.php), or
 * a Player paying a specific club's own dues_amount_kobo. `club` is
 * always set so "every payment touching club X" is one query regardless
 * of who physically paid.
 *
 * slot_key + the unique index on (payable, club, type, slot_key) is the
 * only thing stopping the same slot being paid twice — see
 * PaymentService::slotKeyFor(). confirmed_by/confirmed_at are vestigial
 * (bank transfer, and the admin confirming one by hand, was removed —
 * Paystack is the only method now); completed_at is what a payment's
 * completion is actually dated from.
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'payable_type',
        'payable_id',
        'club_id',
        'type',
        'slot_key',
        'amount',
        'method',
        'status',
        'paystack_reference',
        'certificate_path',
        'confirmed_by',
        'confirmed_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Delegates to the payable — Club and Player both expose isOwnedBy(). */
    public function isOwnedBy(User $user): bool
    {
        return $this->payable instanceof Club || $this->payable instanceof Player
            ? $this->payable->isOwnedBy($user)
            : false;
    }
}
