<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CoordinatorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coordinator extends Model
{
    /** @use HasFactory<CoordinatorFactory> */
    use HasFactory;

    protected $fillable = ['name', 'role', 'zone', 'state', 'email', 'phone', 'bio'];
}
