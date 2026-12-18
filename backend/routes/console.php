<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Modules\Backup\Services\BackupService;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('order-tracking:poll-bitrix', function () {
    app(Bitrix24PollingService::class)->poll();
    $this->info('Bitrix24 poll completed.');
})->purpose('Poll Bitrix24 for won deals and import them');

Artisan::command('backups:run', function () {
    app(BackupService::class)->runScheduled();
    $this->info('Backup completed.');
})->purpose('Create a scheduled backup and delete expired ones');

Schedule::command('backups:run')
    ->everyMinute()
    ->when(fn () => app(BackupService::class)->isDue())
    ->withoutOverlapping();

Schedule::command('order-tracking:poll-bitrix')
    ->everyFiveMinutes()
    ->withoutOverlapping();
