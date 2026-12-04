<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OfficialRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubOfficial extends Model
{
    protected $fillable = [
        'club_id',
        'name',
        'role',
        'phone',
        'address',
        'id_document_path',
    ];

    protected function casts(): array
    {
        return [
            'role' => OfficialRole::class,
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
