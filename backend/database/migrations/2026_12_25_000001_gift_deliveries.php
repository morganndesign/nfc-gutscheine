<?php

declare(strict_types=1);

use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gifts sent to the recipient's e-mail (decision 2026-12-20), now or on a chosen day. Until it is sent the delivery
 * keeps the voucher's gift link, encrypted; it is wiped once sent. Online orders take the same two fields. The online
 * shop comes back (the person chose 2026-12-20), so its menu switch is turned off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('voucher_id')->constrained()->restrictOnDelete();
            $table->string('email', 191);
            $table->string('sender_name', 120)->nullable();
            $table->date('send_on')->nullable();
            // The gift link's QR payload, encrypted; null once sent or cancelled.
            $table->text('payload')->nullable();
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'send_on']);
        });

        Schema::table('online_orders', function (Blueprint $table): void {
            $table->string('recipient_email', 191)->nullable()->after('recipient_name');
            $table->date('send_on')->nullable()->after('recipient_email');
        });

        DB::table('system_settings')->where('key', 'hidden.online_shop')->update(['value' => json_encode(false), 'updated_at' => now()]);
        Cache::forget(SystemSetting::CACHE_KEY);
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table): void {
            $table->dropColumn(['recipient_email', 'send_on']);
        });
        Schema::dropIfExists('gift_deliveries');
    }
};
