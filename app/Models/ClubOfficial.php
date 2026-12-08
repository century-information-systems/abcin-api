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
        'title',
        'phone',
        'address',
        'id_document_path',
        'photo_path',
        'sort_order',
        'show_publicly',
    ];

    protected function casts(): array
    {
        return [
            'role' => OfficialRole::class,
            'show_publicly' => 'boolean',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
