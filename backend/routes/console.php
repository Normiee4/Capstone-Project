<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Modules\Backup\Services\BackupService;
use App\Modules\ModuleRegistry\Services\ModuleSyncService;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('order-tracking:poll-bitrix', function () {
    app(Bitrix24PollingService::class)->poll();
    $this->info('Bitrix24 poll completed.');
})->purpose('Poll Bitrix24 for won deals and import them');

Artisan::command('modules:sync {--due : Only modules whose sync interval is due}', function () {
    $added = app(ModuleSyncService::class)->sync((bool) $this->option('due'));
    $this->info("Module sync added {$added} record(s).");
})->purpose('Copy imported Bitrix24 deals into connected external modules');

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

// Stays after the poll so a sync due in the same minute sees the new deals.
Schedule::command('modules:sync --due')
    ->everyMinute()
    ->withoutOverlapping();
