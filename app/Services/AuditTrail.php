<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuditTrail
{
    public function tournament(int $tournamentId, ?int $actorId, string $action, ?array $before, ?array $after, ?string $reason = null): void
    {
        $id = DB::table('tournament_audit_logs')->insertGetId([
            'tournament_id' => $tournamentId, 'actor_id' => $actorId, 'action' => $action,
            'before' => $before ? json_encode($before) : null, 'after' => $after ? json_encode($after) : null,
            'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->record($action, 'tournament', $tournamentId, 'Tournament '.$tournamentId.' · '.$action, ['reason' => $reason], $actorId ? User::find($actorId) : null, 'tournament-audit:'.$id);
    }

    public function record(string $action, string $subjectType, int|string|null $subjectId, string $label, array $metadata = [], ?User $actor = null, ?string $sourceKey = null): void
    {
        $actor ??= auth()->user();
        DB::table('audit_logs')->insertOrIgnore([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'actor_role' => $actor?->getRoleNames()->first() ?? 'System',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'subject_label' => $label,
            'metadata' => json_encode($metadata),
            'source_key' => $sourceKey,
            'created_at' => now(),
        ]);
    }
}
