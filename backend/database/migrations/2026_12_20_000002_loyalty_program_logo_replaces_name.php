<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A logo replaces the restaurant's name on the Wallet pass (decision 2026-12-18): with a logo the name only shows
 * when the restaurant turns it on, without one the name always shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->boolean('show_name')->default(false)->change();
        });
        DB::table('loyalty_programs')->update(['show_name' => false]);
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table): void {
            $table->boolean('show_name')->default(true)->change();
        });
    }
};
