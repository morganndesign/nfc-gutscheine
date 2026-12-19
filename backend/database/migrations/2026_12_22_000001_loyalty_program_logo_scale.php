<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How large the logo is drawn in Apple Wallet's logo box (160 × 50 pt, top left), in percent of the box height. Below
 * 100 the logo gets a transparent margin, so it no longer touches the card's top and left edge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->unsignedTinyInteger('logo_scale')->default(80)->after('show_name');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->dropColumn('logo_scale');
        });
    }
};
