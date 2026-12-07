<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M7 — a club sets its own monthly due for its players (not a platform-wide
 * amount). Null or 0 means dues are off: that club's members owe nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->unsignedBigInteger('monthly_dues_kobo')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            $table->dropColumn('monthly_dues_kobo');
        });
    }
};
