<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Wallet: when the guest first asked for the "Add to Google Wallet" link. Only those cards' Wallet objects
 * are updated after a booking (Google pushes the change to the phone itself).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_cards', function (Blueprint $table): void {
            $table->timestamp('google_wallet_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_cards', function (Blueprint $table): void {
            $table->dropColumn('google_wallet_at');
        });
    }
};
