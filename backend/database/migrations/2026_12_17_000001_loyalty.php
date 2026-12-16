<?php

declare(strict_types=1);

use App\Support\Database\AppendOnlyTriggers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty module (decision 2026-12-16): stamp and points programs, their rewards, the guests' member cards and the
 * cards' history. The history is append-only and hash-chained per restaurant, like the voucher ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            // Stamps: the stamps that fill a card. Points: points per 1.00 of the restaurant's currency.
            $table->unsignedSmallInteger('stamps_required')->nullable();
            $table->unsignedSmallInteger('points_per_unit')->nullable();
            $table->unsignedInteger('welcome_bonus')->default(0);
            $table->char('color', 7)->default('#1F2937');
            // Public join link /l/{join_code}; random, so programs cannot be enumerated.
            $table->string('join_code', 16)->unique();
            $table->boolean('join_enabled')->default(true);
            $table->boolean('ask_phone')->default(false);
            $table->boolean('ask_birthday')->default(false);
            $table->string('terms', 2000)->nullable();
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('loyalty_rewards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            // Stamps or points the reward takes off the card.
            $table->unsignedInteger('cost');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['program_id', 'active']);
        });

        Schema::create('loyalty_cards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('program_id')->constrained('loyalty_programs')->restrictOnDelete();
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            // Shown on the card and searchable by staff; not a credential.
            $table->string('number', 12);
            // The card's QR ("GCPL1." + 32 random bytes): its hash finds the card, the encrypted copy rebuilds the
            // guest's card page and, later, the Wallet pass.
            $table->char('qr_hash', 64)->unique();
            $table->text('qr_secret');
            // The guest's own link to the card page (hash only).
            $table->char('view_token_hash', 64)->unique();
            $table->unsignedInteger('balance')->default(0);
            $table->unsignedInteger('lifetime_earned')->default(0);
            $table->unsignedInteger('rewards_redeemed')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->timestamp('last_visit_at')->nullable();
            $table->date('birthday')->nullable();
            $table->string('status', 10)->default('active');
            $table->timestamps();

            $table->unique(['program_id', 'customer_id']);
            $table->unique(['restaurant_id', 'number']);
            $table->index(['restaurant_id', 'program_id', 'last_visit_at']);
        });

        Schema::create('loyalty_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Plain references, like the ledger: the history outlives what it describes.
            $table->uuid('restaurant_id');
            $table->uuid('card_id');
            $table->string('type', 10);
            $table->integer('amount');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->uuid('reward_id')->nullable();
            $table->string('reward_name', 120)->nullable();
            // Points programs: the bill the points were given for (minor units).
            $table->unsignedInteger('spend')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->uuid('user_id')->nullable();
            $table->uuid('device_id')->nullable();
            $table->timestamp('created_at', 6)->useCurrent();
            $table->string('chain_scope', 36);
            $table->unsignedBigInteger('chain_seq');
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64);

            $table->unique(['chain_scope', 'chain_seq']);
            $table->unique(['restaurant_id', 'idempotency_key']);
            $table->index(['card_id', 'created_at']);
            $table->index(['restaurant_id', 'created_at']);
        });

        AppendOnlyTriggers::create('loyalty_events');
    }

    public function down(): void
    {
        AppendOnlyTriggers::drop('loyalty_events');
        Schema::dropIfExists('loyalty_events');
        Schema::dropIfExists('loyalty_cards');
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('loyalty_programs');
    }
};
