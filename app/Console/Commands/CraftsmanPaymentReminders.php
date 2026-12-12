<?php

namespace App\Console\Commands;

use App\Services\CraftsmanPaymentService;
use Illuminate\Console\Command;

class CraftsmanPaymentReminders extends Command
{
    protected $signature = 'craftsmen:remind';

    protected $description = 'Reminds the project manager and the admins of craftsman payments due within 2 days';

    public function handle(CraftsmanPaymentService $payments): int
    {
        $this->info('Reminded on '.$payments->remind().' craftsman payments.');

        return self::SUCCESS;
    }
}
