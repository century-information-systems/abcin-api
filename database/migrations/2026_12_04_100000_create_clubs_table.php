<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clubs', function (Blueprint $table) {
            $table->id();
            // The club's login account. Nullable so a Super Admin could add a
            // club without one later; unique because one account = one club.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            // Human-readable ID shown in the UI (e.g. "LBC-001"). Generated
            // from the name's initials + the row id, so it is always unique.
            $table->string('club_code')->nullable()->unique();
            $table->string('name');
            $table->string('address');
            $table->string('state')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('cac_document_path')->nullable();
            $table->string('chairman_name');
            $table->date('registration_date');
            $table->string('status')->default('pending')->index(); // pending | active | suspended
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clubs');
    }
};
