<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes on takeoff lines and openings hold the arithmetic behind a quantity (often written by
 * the drawing analysis), which doesn't fit in 255 characters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('takeoff_space_items', fn (Blueprint $table) => $table->text('notes')->nullable()->change());
        Schema::table('takeoff_openings', fn (Blueprint $table) => $table->text('notes')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('takeoff_space_items', fn (Blueprint $table) => $table->string('notes')->nullable()->change());
        Schema::table('takeoff_openings', fn (Blueprint $table) => $table->string('notes')->nullable()->change());
    }
};
