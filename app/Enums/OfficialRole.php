<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Club officials/excos. Chairman is required (one per club); the rest are
 * optional — CR-12 extended this list past the original five; `Other`
 * carries a free-text `title` on the row itself for anything not listed.
 */
enum OfficialRole: string
{
    case Chairman = 'chairman';
    case ViceChairman = 'vice_chairman';
    case Secretary = 'secretary';
    case AssistantSecretary = 'assistant_secretary';
    case Treasurer = 'treasurer';
    case FinancialSecretary = 'financial_secretary';
    case Coach = 'coach';
    case PublicRelationsOfficer = 'pro';
    case WelfareOfficer = 'welfare_officer';
    case TechnicalDirector = 'technical_director';
    case ExOfficio = 'ex_officio';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
