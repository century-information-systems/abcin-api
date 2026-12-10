<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'status',
        'must_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function otps(): HasMany
    {
        return $this->hasMany(Otp::class);
    }

    /** The club this account manages (Club role only). */
    public function club(): HasOne
    {
        return $this->hasOne(Club::class);
    }

    /** The player profile for this account (Player role, linked in M4). */
    public function player(): HasOne
    {
        return $this->hasOne(Player::class);
    }

    /** The coordinator record this account was assigned (Coordinator role). */
    public function coordinator(): HasOne
    {
        return $this->hasOne(Coordinator::class);
    }

    /**
     * The single role this user was registered as (club/player/super_admin/...).
     * Spatie supports multiple roles per user, but ABCIN assigns exactly one.
     */
    public function primaryRoleName(): ?string
    {
        return $this->getRoleNames()->first();
    }
}
