<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('order-tracking:poll-bitrix', function () {
    app(Bitrix24PollingService::class)->poll();
    $this->info('Bitrix24 poll completed.');
})->purpose('Poll Bitrix24 for won deals and import them');

Schedule::command('order-tracking:poll-bitrix')
    ->everyFiveMinutes()
    ->withoutOverlapping();
