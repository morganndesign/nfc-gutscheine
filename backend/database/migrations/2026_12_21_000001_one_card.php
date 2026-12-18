<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One card for everything (decision 2026-12-18, a trial behind a switch): a restaurant may put a guest's money (their
 * vouchers) and all of its loyalty programs on one Wallet card. Additive only: off, everything works as before, and
 * dropping these columns removes the feature without touching any existing card, voucher or booking.
 *
 * - `restaurant_settings.one_card`: the restaurant's switch (off by default).
 * - `media.loyalty_card_id`: a voucher carried by a guest's loyalty card (a `wallet` medium). The card's QR spends it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table): void {
            $table->boolean('one_card')->default(false);
        });
        Schema::table('media', function (Blueprint $table): void {
            $table->foreignUuid('loyalty_card_id')->nullable()->constrained('loyalty_cards')->restrictOnDelete();
            $table->index(['loyalty_card_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropIndex(['loyalty_card_id', 'status']);
            $table->dropConstrainedForeignId('loyalty_card_id');
        });
        Schema::table('restaurant_settings', function (Blueprint $table): void {
            $table->dropColumn('one_card');
        });
    }
};
