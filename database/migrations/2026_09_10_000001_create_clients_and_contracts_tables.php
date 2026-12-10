<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('phone')->index();
            $table->string('email')->nullable();
            $table->string('national_id_or_tax')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('contract_number')->unique();
            $table->string('title');
            $table->enum('pricing_model', [
                'fixed_price',
                'cost_plus_percent',
                'hybrid'
            ])->default('cost_plus_percent');
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('management_fee_percentage', 5, 2)->default(0.00);
            $table->decimal('initial_deposit', 12, 2)->default(0.00);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->enum('status', ['draft', 'active', 'completed', 'suspended', 'cancelled'])->default('draft');
            $table->text('terms_and_conditions')->nullable();
            $table->string('contract_file_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('clients');
    }
};
