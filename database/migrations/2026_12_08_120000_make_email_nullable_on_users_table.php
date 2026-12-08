<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email becomes optional at registration (phone is always required, so
 * every account still has at least one identifier) — a user who registers
 * with no email skips OTP verification entirely (see AuthService::register)
 * and is activated immediately, since there's nowhere to send a code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->change();
        });
    }
};
