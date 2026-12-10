<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The eight ABCIN user roles (see §2 "Roles & Permissions" in the
 * Requirements doc). Technical was added post-M7: tournaments & match
 * results, rankings, and verifying a player's identity. Coordinator was
 * added post-M11: a real login for a State Coordinator/Zonal Rep — see
 * App\Models\Coordinator::coversState() for how its access is scoped to
 * the clubs/players in its own zone, never every club in the system.
 *
 * Backed by Spatie\Permission\Models\Role rows with these exact names —
 * RoleSeeder creates one Spatie role per case below.
 */
enum Role: string
{
    case SuperAdmin = 'super_admin';
    case ContentManager = 'content_manager';
    case Secretary = 'secretary';
    case FinancialSecretary = 'financial_secretary';
    case Club = 'club';
    case Player = 'player';
    case Technical = 'technical';
    case Coordinator = 'coordinator';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::ContentManager => 'Content Manager',
            self::Secretary => 'Secretary',
            self::FinancialSecretary => 'Financial Secretary',
            self::Club => 'Club',
            self::Player => 'Player',
            self::Technical => 'Technical',
            self::Coordinator => 'Coordinator',
        };
    }
}
