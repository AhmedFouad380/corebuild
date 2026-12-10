<?php

namespace Tests\Concerns;

use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryType;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Project;
use App\Models\Treasury;
use App\Models\User;

trait BuildsFinanceFixtures
{
    protected function userWithRole(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    protected function makeTreasury(TreasuryPurpose $purpose, float $opening = 0): Treasury
    {
        return Treasury::create([
            'name' => $purpose->getLabel(),
            'purpose' => $purpose,
            'type' => TreasuryType::CashSafe,
            'opening_balance' => $opening,
            'currency' => 'EGP',
            'is_active' => true,
        ]);
    }

    protected function makeProject(): Project
    {
        $client = Client::create(['name' => 'عميل تجريبي', 'phone' => '0100000000']);
        $contract = Contract::create([
            'client_id' => $client->id,
            'contract_number' => 'CNT-'.uniqid(),
            'title' => 'عقد تجريبي',
            'pricing_model' => 'cost_plus_percent',
            'management_fee_percentage' => 10,
            'status' => 'active',
        ]);

        return Project::create([
            'contract_id' => $contract->id,
            'client_id' => $client->id,
            'project_code' => 'PRJ-'.uniqid(),
            'name' => 'مشروع تجريبي',
            'management_fee_percentage' => 10,
            'status' => 'in_progress',
        ]);
    }

    protected function balanceOf(Treasury $treasury): float
    {
        return (float) $treasury->fresh()->current_balance;
    }
}
