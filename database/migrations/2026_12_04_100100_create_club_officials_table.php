<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_officials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('role'); // chairman (required, one per club) | secretary | treasurer | coach | other
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('id_document_path')->nullable();
            $table->timestamps();

            $table->index(['club_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_officials');
    }
};
