<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameResult extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['side_a' => 'array', 'side_b' => 'array', 'played_on' => 'date'];
    }
}
