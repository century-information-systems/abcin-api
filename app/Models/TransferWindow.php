<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TransferWindowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferWindow extends Model
{
    /** @use HasFactory<TransferWindowFactory> */
    use HasFactory;

    protected $fillable = ['name', 'opens_at', 'closes_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
