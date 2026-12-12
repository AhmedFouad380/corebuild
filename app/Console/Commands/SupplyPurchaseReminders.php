<?php

namespace App\Console\Commands;

use App\Services\SupplyPlanService;
use Illuminate\Console\Command;

class SupplyPurchaseReminders extends Command
{
    protected $signature = 'supply:remind';

    protected $description = 'Reminds engineers (5 days before) and admins (3 days before) of materials not ordered yet';

    public function handle(SupplyPlanService $plan): int
    {
        $sent = $plan->purchaseReminders();
        $this->info("Reminded engineers on {$sent['engineers']} requests, admins on {$sent['admins']}.");

        return self::SUCCESS;
    }
}
