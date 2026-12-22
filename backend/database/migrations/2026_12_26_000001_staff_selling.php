<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who sells vouchers (decision 2026-12-22): the owner chooses per person. Null keeps what the role may do
 * (managers sell, waiters do not), so nothing changes until the owner decides.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_sell_vouchers')->nullable()->after('can_give_loyalty');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('can_sell_vouchers');
        });
    }
};
