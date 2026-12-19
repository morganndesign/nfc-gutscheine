<?php

declare(strict_types=1);

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Switches that hide dashboard features left over from the voucher-only system (decision 2026-12-19). Only the
 * menu entries and settings tabs disappear; nothing is deleted or refused. The values are what the owner chose.
 */
return new class extends Migration
{
    /** @var array<string, array{bool, string}> */
    private array $settings = [
        'hidden.online_shop' => [true, 'Hide the online voucher shop tab in restaurant settings. Nothing is deleted.'],
        'hidden.pos' => [true, 'Hide the POS systems tab and the POS partners page. Nothing is deleted.'],
        'hidden.cash_up' => [true, 'Hide the cash-up page. Nothing is deleted.'],
        'hidden.web_till' => [true, 'Hide the browser till for redeeming vouchers. Nothing is deleted.'],
        'hidden.api' => [true, 'Hide the API tokens tab in restaurant settings. Nothing is deleted.'],
        'hidden.nfc_cards' => [true, 'Hide the NFC cards and card batches pages. Nothing is deleted.'],
    ];

    public function up(): void
    {
        foreach ($this->settings as $key => [$value, $description]) {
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
        Cache::forget(SystemSetting::CACHE_KEY);
    }

    public function down(): void
    {
        DB::table('system_settings')->whereIn('key', array_keys($this->settings))->delete();
        Cache::forget(SystemSetting::CACHE_KEY);
    }
};
