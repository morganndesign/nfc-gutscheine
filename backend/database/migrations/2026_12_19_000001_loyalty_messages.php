<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loyalty messages (Faza 3): the owner writes to the members of a program and the text appears on their Wallet pass
 * with a notification on the lock screen. Automatic birthday greetings, and the restaurant's location on the pass
 * (the iPhone offers the card on the lock screen near the restaurant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->string('birthday_message', 300)->nullable()->after('terms');
            $table->decimal('location_lat', 9, 6)->nullable()->after('birthday_message');
            $table->decimal('location_lng', 9, 6)->nullable()->after('location_lat');
            $table->string('location_text', 120)->nullable()->after('location_lng');
        });

        Schema::table('loyalty_cards', function (Blueprint $table): void {
            // The latest message on the pass (Wallet shows it with a notification when it changes).
            $table->string('message', 500)->nullable()->after('birthday');
            $table->timestamp('message_at')->nullable()->after('message');
            // The day the last birthday greeting went out, so a guest gets one per year.
            $table->date('birthday_greeted_on')->nullable()->after('message_at');
        });

        Schema::create('loyalty_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('restaurant_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('program_id')->constrained('loyalty_programs')->restrictOnDelete();
            // manual (from the dashboard) or birthday (automatic, one row per program and day).
            $table->string('kind', 10);
            $table->string('audience', 20);
            $table->string('body', 500);
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('wallet_devices')->default(0);
            $table->uuid('user_id')->nullable();
            $table->timestamps();

            $table->index(['program_id', 'created_at']);
            $table->index(['restaurant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_messages');
        Schema::table('loyalty_cards', function (Blueprint $table): void {
            $table->dropColumn(['message', 'message_at', 'birthday_greeted_on']);
        });
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->dropColumn(['birthday_message', 'location_lat', 'location_lng', 'location_text']);
        });
    }
};
