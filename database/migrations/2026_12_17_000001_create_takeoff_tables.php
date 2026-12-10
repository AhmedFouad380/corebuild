<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The takeoff form ("استمارة الحصر"): the project's spaces with their dimensions, the finish
 * of each surface (as catalog items and how to measure them) and the doors and windows.
 * TakeoffService turns it into quantities for the project's items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('takeoff_spaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type');
            $table->unsignedSmallInteger('count')->default(1);     // identical spaces
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            $table->decimal('area', 10, 2)->nullable();            // override for non-rectangular spaces
            $table->decimal('perimeter', 10, 2)->nullable();       // override for non-rectangular spaces
            $table->string('source')->default('manual');           // manual | ai
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'sort_order']);
        });

        Schema::create('takeoff_space_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeoff_space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_item_id')->constrained()->restrictOnDelete();
            $table->string('basis');
            $table->decimal('from_height', 8, 2)->nullable();      // wall band, from the floor
            $table->decimal('to_height', 8, 2)->nullable();        // null = up to the ceiling
            $table->decimal('quantity', 12, 3)->nullable();        // for the fixed basis
            $table->string('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('takeoff_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeoff_space_id')->constrained()->cascadeOnDelete();
            $table->foreignId('other_space_id')->nullable()->constrained('takeoff_spaces')->nullOnDelete();
            $table->foreignId('work_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code')->nullable();                    // D1, W2
            $table->string('kind');
            $table->decimal('width', 8, 2);
            $table->decimal('height', 8, 2);
            $table->decimal('sill_height', 8, 2)->default(0);
            $table->unsignedSmallInteger('count')->default(1);
            $table->string('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeoff_openings');
        Schema::dropIfExists('takeoff_space_items');
        Schema::dropIfExists('takeoff_spaces');
    }
};
