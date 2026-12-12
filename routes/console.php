<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purchase reminders for material requests not ordered yet (SupplyPlanService).
Schedule::command('supply:remind')->dailyAt('08:00');

// Craftsman payments due soon (CraftsmanPaymentService).
Schedule::command('craftsmen:remind')->dailyAt('08:05');

// Client custody that will not cover the coming two weeks (CustodyForecast).
Schedule::command('custody:check')->dailyAt('08:10');
