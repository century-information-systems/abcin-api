<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The whole double-payment defence lives in one unique index. slot_key
 * names the "slot" a payment occupies for its type — 'once' for a
 * registration, a year ('2027') for a renewal or yearly dues, a
 * year-month ('2026-12') for monthly dues. A completed or pending row
 * holds its slot; a failed row has slot_key set back to null so NULLs
 * (which never collide in a unique index) free it for a genuine retry.
 * completed_at is a dedicated timestamp for when a payment actually
 * completed, independent of confirmed_at (which only ever meant
 * "a human confirmed a bank transfer" — a dead concept Paystack-only
 * payments never set, which is why renewalDueDate() was reading null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('slot_key')->nullable()->after('type');
            $table->timestamp('completed_at')->nullable()->after('confirmed_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->renameColumn('receipt_path', 'certificate_path');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unique(
                ['payable_type', 'payable_id', 'club_id', 'type', 'slot_key'],
                'payments_slot_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_slot_unique');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->renameColumn('certificate_path', 'receipt_path');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['slot_key', 'completed_at']);
        });
    }
};
