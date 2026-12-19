<?php

declare(strict_types=1);

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * The hidden-feature switches (2026_12_24_000001) were inserted with the query builder, which does not clear the
 * cached copy of all system settings (kept forever in Redis). Until that copy is dropped the server keeps answering
 * as if the switches did not exist, so nothing was hidden. Drop it so the next read sees the new rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Cache::forget(SystemSetting::CACHE_KEY);
    }

    public function down(): void
    {
        Cache::forget(SystemSetting::CACHE_KEY);
    }
};
