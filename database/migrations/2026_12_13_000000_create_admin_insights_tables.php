<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_payments', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('status');
        });
        DB::table('tournament_payments')->where('status', 'completed')->update(['completed_at' => DB::raw('updated_at')]);
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
            $table->timestamps();
        });
        DB::table('settings')->insert([
            ['key' => 'club_registration_fee', 'value' => (string) config('payments.club_registration_kobo'), 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'club_renewal_fee', 'value' => (string) config('payments.club_renewal_kobo'), 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('actor_role');
            $table->string('action');
            $table->string('subject_type');
            $table->string('subject_id')->nullable();
            $table->string('subject_label');
            $table->json('metadata')->nullable();
            $table->string('source_key')->nullable()->unique();
            $table->timestamp('created_at');
            $table->index(['action', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });
        if (Schema::hasTable('tournament_audit_logs')) {
            DB::table('tournament_audit_logs')->orderBy('id')->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    $actor = $row->actor_id ? DB::table('users')->find($row->actor_id) : null;
                    DB::table('audit_logs')->insert([
                        'actor_id' => $actor?->id,
                        'actor_name' => $actor?->name ?? 'System',
                        'actor_role' => 'Unknown',
                        'action' => $row->action,
                        'subject_type' => 'tournament',
                        'subject_id' => (string) $row->tournament_id,
                        'subject_label' => 'Tournament '.$row->tournament_id.' · '.$row->action,
                        'metadata' => json_encode(['reason' => $row->reason]),
                        'source_key' => 'tournament-audit:'.$row->id,
                        'created_at' => $row->created_at,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::table('tournament_payments', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
