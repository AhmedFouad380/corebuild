<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            // Drafted by the system from the budget and the detailed schedule (SupplyPlanService).
            $table->boolean('auto_generated')->default(false)->after('requested_by');
            // Purchase reminders already sent for the current needed_by_date.
            $table->timestamp('engineer_reminded_at')->nullable()->after('auto_generated');
            $table->timestamp('admin_reminded_at')->nullable()->after('engineer_reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dropColumn(['auto_generated', 'engineer_reminded_at', 'admin_reminded_at']);
        });
    }
};
