<?php

use App\Modules\Backup\Services\BackupService;
use App\Modules\ModuleRegistry\Services\ModuleSyncService;
use App\Modules\OrderTracking\Services\RegistryImportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('order-tracking:import-records', function () {
    $created = app(RegistryImportService::class)->importPending();
    $this->info("Created {$created} deal(s).");
})->purpose('Create Order Tracking deals from won Module Registry records');

Artisan::command('modules:sync {--due : Only modules whose sync interval is due}', function () {
    $added = app(ModuleSyncService::class)->sync((bool) $this->option('due'));
    $this->info("Module sync added {$added} record(s).");
})->purpose('Copy won Bitrix24 deals into connected external modules');

Artisan::command('backups:run', function () {
    app(BackupService::class)->runScheduled();
    $this->info('Backup completed.');
})->purpose('Create a scheduled backup and delete expired ones');

Schedule::command('backups:run')
    ->everyMinute()
    ->when(fn () => app(BackupService::class)->isDue())
    ->withoutOverlapping();

Schedule::command('modules:sync --due')
    ->everyMinute()
    ->withoutOverlapping();

// Stays after the sync so deals found in the same minute are imported right away.
Schedule::command('order-tracking:import-records')
    ->everyMinute()
    ->withoutOverlapping();
