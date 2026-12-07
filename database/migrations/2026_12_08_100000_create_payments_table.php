<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M7 — three money flows share this one table:
 *   - club_registration / club_renewal: payable is a Club, paying ABCIN a
 *     fixed platform fee (amount comes from config, not this row's club).
 *   - player_dues: payable is a Player, paying a specific club's own
 *     monthly_dues_kobo — a player with both a primary and secondary club
 *     pays each separately, so club_id disambiguates which.
 * club_id is always set (equal to payable_id for the club-paid types) so
 * "every payment touching club X" is one query regardless of who paid.
 * Amount is always kobo (integer, matches Paystack) — never a float, so it
 * stays exact through verification and is only formatted to Naira at
 * render time. A bank transfer sits pending until an admin reconciles it
 * by hand; a Paystack payment only ever completes from the webhook after
 * server-side re-verification, never from the frontend's redirect alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->morphs('payable');
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // club_registration | club_renewal | player_dues | event_fee
            $table->unsignedBigInteger('amount'); // kobo
            $table->string('method'); // paystack | bank_transfer
            $table->string('status')->default('pending')->index(); // pending | completed | failed
            $table->string('paystack_reference')->nullable()->unique();
            $table->string('receipt_path')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
