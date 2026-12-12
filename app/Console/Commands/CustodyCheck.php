<?php

namespace App\Console\Commands;

use App\Services\CustodyForecast;
use Illuminate\Console\Command;

class CustodyCheck extends Command
{
    protected $signature = 'custody:check';

    protected $description = 'Tells the project manager and the admins when a client\'s custody will not cover the next 14 days';

    public function handle(CustodyForecast $forecast): int
    {
        $this->info('Warned on '.$forecast->notifyLow().' projects.');

        return self::SUCCESS;
    }
}
