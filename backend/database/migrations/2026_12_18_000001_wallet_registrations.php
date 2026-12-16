<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apple Wallet: which iPhones (Wallet's device library id and push token) hold which loyalty card, so a booking can
 * tell those phones to fetch the new pass. Removed when the guest deletes the pass or Apple reports the token gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_registrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('card_id')->constrained('loyalty_cards')->cascadeOnDelete();
            $table->string('device_library_id', 128);
            $table->string('push_token', 255);
            $table->timestamps();

            $table->unique(['device_library_id', 'card_id']);
            $table->index('card_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_registrations');
    }
};
