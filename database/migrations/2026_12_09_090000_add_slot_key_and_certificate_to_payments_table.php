<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        // Guards make this safe to re-run after a partial failure (e.g. the
        // unique index below hitting MySQL's key-length limit on an
        // environment that got this far before erroring out).
        if (! Schema::hasColumn('payments', 'slot_key')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('slot_key')->nullable()->after('type');
            });
        }

        if (! Schema::hasColumn('payments', 'completed_at')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->timestamp('completed_at')->nullable()->after('confirmed_at');
            });
        }

        if (Schema::hasColumn('payments', 'receipt_path') && ! Schema::hasColumn('payments', 'certificate_path')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->renameColumn('receipt_path', 'certificate_path');
            });
        }

        // payable_type + type + slot_key as full-length utf8mb4 varchars
        // blow past MySQL's 3072-byte max key length. None of the three
        // ever needs more than a few dozen characters, so on MySQL the
        // index keys on a prefix of each instead of the whole column
        // (plain Schema::unique() has no prefix-length option, hence raw
        // SQL — only MySQL supports index prefix lengths at all, so other
        // drivers, e.g. sqlite in tests, keep the plain composite index).
        if (! $this->slotUniqueIndexExists()) {
            if (DB::connection()->getDriverName() === 'mysql') {
                DB::statement(
                    'alter table `payments` add unique `payments_slot_unique`'
                    .' (`payable_type`(100), `payable_id`, `club_id`, `type`(50), `slot_key`(50))',
                );
            } else {
                Schema::table('payments', function (Blueprint $table) {
                    $table->unique(
                        ['payable_type', 'payable_id', 'club_id', 'type', 'slot_key'],
                        'payments_slot_unique',
                    );
                });
            }
        }
    }

    public function down(): void
    {
        if ($this->slotUniqueIndexExists()) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique('payments_slot_unique');
            });
        }

        if (Schema::hasColumn('payments', 'certificate_path') && ! Schema::hasColumn('payments', 'receipt_path')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->renameColumn('certificate_path', 'receipt_path');
            });
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(array_filter([
                Schema::hasColumn('payments', 'slot_key') ? 'slot_key' : null,
                Schema::hasColumn('payments', 'completed_at') ? 'completed_at' : null,
            ]));
        });
    }

    private function slotUniqueIndexExists(): bool
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return DB::select("show index from payments where Key_name = 'payments_slot_unique'") !== [];
        }

        return Schema::getIndexes('payments') !== []
            && in_array('payments_slot_unique', array_column(Schema::getIndexes('payments'), 'name'), true);
    }
};
