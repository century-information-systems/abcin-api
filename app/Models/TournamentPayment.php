<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TournamentPayment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['refund_review_required' => 'boolean'];
    }
}
