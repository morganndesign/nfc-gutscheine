<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Product modules (decision 2026-12-16): vouchers, physical cards and loyalty can each be switched off for the
 * whole platform (system settings) and per restaurant (restaurant_settings). Existing restaurants keep what they
 * use today: vouchers and cards on, loyalty off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table): void {
            $table->boolean('module_vouchers')->default(true);
            $table->boolean('module_cards')->default(true);
            $table->boolean('module_loyalty')->default(false);
        });

        $settings = [
            ['modules.vouchers', true, 'Gift vouchers module (sale, printable QR, redemption, online shop, POS partners). Off: hidden and refused for every restaurant.'],
            ['modules.cards', true, 'Physical NFC gift cards module. Off: hidden and refused for every restaurant.'],
            ['modules.loyalty', false, 'Loyalty cards module (Apple and Google Wallet). Off: hidden and refused for every restaurant.'],
        ];
        foreach ($settings as [$key, $value, $description]) {
            if (DB::table('system_settings')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('system_settings')->insert([
                'id' => (string) Str::uuid(),
                'key' => $key,
                'value' => json_encode($value),
                'type' => 'boolean',
                'description' => $description,
                'is_public' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table): void {
            $table->dropColumn(['module_vouchers', 'module_cards', 'module_loyalty']);
        });
        DB::table('system_settings')->whereIn('key', ['modules.vouchers', 'modules.cards', 'modules.loyalty'])->delete();
    }
};
