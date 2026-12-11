<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('organiser')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('venue');
            $table->string('address')->nullable();
            $table->string('state')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->dateTime('registration_opens_at');
            $table->dateTime('registration_closes_at');
            $table->dateTime('registration_closed_at')->nullable();
            $table->string('banner_path')->nullable();
            $table->string('rules_path')->nullable();
            $table->string('status')->default('draft');
            $table->string('fee_model')->default('free');
            $table->unsignedBigInteger('tournament_fee_kobo')->default(0);
            $table->unsignedSmallInteger('max_events_per_player')->nullable();
            $table->unsignedBigInteger('prize_pool_kobo')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('tournament_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('division');
            $table->string('gender_rule');
            $table->unsignedTinyInteger('side_size');
            $table->unsignedTinyInteger('minimum_age')->nullable();
            $table->unsignedTinyInteger('maximum_age_exclusive')->nullable();
            $table->string('format');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->unsignedBigInteger('fee_kobo')->default(0);
            $table->timestamps();
            $table->unique(['tournament_id', 'code']);
        });

        Schema::create('event_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('players');
            $table->foreignId('partner_id')->nullable()->constrained('players');
            $table->string('status');
            $table->dateTime('offered_at')->nullable();
            $table->dateTime('partner_accepted_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['tournament_event_id', 'status']);
        });

        Schema::create('tournament_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tournament_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('player_id')->constrained('players');
            $table->string('slot_key');
            $table->unsignedBigInteger('amount_kobo');
            $table->string('status')->default('pending');
            $table->string('paystack_reference')->unique();
            $table->text('authorization_url')->nullable();
            $table->boolean('refund_review_required')->default(false);
            $table->timestamps();
            $table->unique(['player_id', 'slot_key'], 'tournament_payment_slot');
        });

        Schema::create('tournament_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_audit_logs');
        Schema::dropIfExists('tournament_payments');
        Schema::dropIfExists('event_entries');
        Schema::dropIfExists('tournament_events');
        Schema::dropIfExists('tournaments');
    }
};
