<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The automatic "we miss you" message (sent by itself once a guest has not been in for winback_days, once per absence;
 * loyalty_cards.winback_sent_at remembers it) and more links for the back of the Wallet pass and the guest's card page:
 * menu, Google review, Instagram, Facebook, TikTok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->string('winback_message', 300)->nullable()->after('birthday_message');
            $table->unsignedSmallInteger('winback_days')->default(30)->after('winback_message');
            $table->string('info_menu_url', 500)->nullable()->after('info_privacy_url');
            $table->string('info_review_url', 500)->nullable()->after('info_menu_url');
            $table->string('info_instagram_url', 500)->nullable()->after('info_review_url');
            $table->string('info_facebook_url', 500)->nullable()->after('info_instagram_url');
            $table->string('info_tiktok_url', 500)->nullable()->after('info_facebook_url');
        });

        Schema::table('loyalty_cards', function (Blueprint $table): void {
            $table->timestamp('winback_sent_at')->nullable()->after('birthday_greeted_on');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_cards', function (Blueprint $table): void {
            $table->dropColumn('winback_sent_at');
        });
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->dropColumn(['winback_message', 'winback_days', 'info_menu_url', 'info_review_url', 'info_instagram_url', 'info_facebook_url', 'info_tiktok_url']);
        });
    }
};
