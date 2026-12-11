<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BracketMatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_bye' => 'boolean'];
    }

    public function bracket(): BelongsTo
    {
        return $this->belongsTo(Bracket::class);
    }
}
