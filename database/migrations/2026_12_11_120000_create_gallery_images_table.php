<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Content-Manager-owned photo gallery. Same lifecycle as the news and
 * leadership content: uploaded as a draft (is_published = false) until the
 * Content Manager publishes it, then shown on the public gallery page and
 * the landing page's gallery strip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_images', function (Blueprint $table) {
            $table->id();
            $table->string('image_path');
            $table->string('alt');
            $table->string('caption')->nullable();
            $table->string('event')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('collection')->default('championships');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['collection', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_images');
    }
};
