<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid adverts shown on the public site. Payment happens outside the
 * system (the internal `notes` column holds the reference); an advert goes
 * live and expires on its own between starts_at and ends_at (stored in UTC,
 * entered by admins as Lagos dates), with is_active as a manual pause.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('advertiser', 120);
            $table->string('placement');
            $table->string('image_path');
            $table->string('mobile_image_path')->nullable();
            $table->string('alt_text');
            $table->string('link_url', 2048)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedTinyInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['placement', 'is_active', 'starts_at', 'ends_at'], 'advertisements_live_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
