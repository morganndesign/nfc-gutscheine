<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The look of a program's Wallet pass, set by the restaurant in the dashboard: text and stamp colours, whether the
 * restaurant's name stands next to the logo, and three optional pictures (the program's own logo, a strip picture
 * behind the stamps, a stamp icon). The pictures are re-encoded PNGs, base64 in the database like the restaurant
 * logo, so backups carry them; the *_version columns are their hashes and change the URLs Google fetches.
 * The info_* columns are what guests find on the back of the pass (tappable links for booking, phone, e-mail, ...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->char('text_color', 7)->nullable()->after('color');
            $table->char('stamp_color', 7)->nullable()->after('text_color');
            $table->boolean('show_name')->default(true)->after('stamp_color');
            $table->char('logo_version', 64)->nullable()->after('show_name');
            $table->char('strip_version', 64)->nullable()->after('logo_version');
            $table->char('stamp_version', 64)->nullable()->after('strip_version');
            $table->string('info_reservation_url', 500)->nullable()->after('stamp_version');
            $table->string('info_phone', 40)->nullable()->after('info_reservation_url');
            $table->string('info_email', 190)->nullable()->after('info_phone');
            $table->string('info_website', 500)->nullable()->after('info_email');
            $table->string('info_address', 300)->nullable()->after('info_website');
            $table->string('info_hours', 1000)->nullable()->after('info_address');
            $table->string('info_privacy_url', 500)->nullable()->after('info_hours');
        });

        Schema::create('loyalty_program_images', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            // logo | strip | stamp
            $table->string('kind', 10);
            $table->string('mime', 30);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->longText('data');
            $table->timestamps();

            $table->unique(['program_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_program_images');
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->dropColumn(['text_color', 'stamp_color', 'show_name', 'logo_version', 'strip_version', 'stamp_version',
                'info_reservation_url', 'info_phone', 'info_email', 'info_website', 'info_address', 'info_hours', 'info_privacy_url']);
        });
    }
};
