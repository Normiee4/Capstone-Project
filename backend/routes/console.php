<?php

use App\Models\OrderTracking\Brand;
use App\Models\OrderTracking\Category;
use App\Modules\Backup\Services\BackupService;
use App\Modules\ModuleRegistry\Services\ModuleSyncService;
use App\Modules\OrderTracking\Services\RegistryImportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('order-tracking:import-records', function () {
    $created = app(RegistryImportService::class)->importPending();
    $this->info("Created {$created} deal(s).");
})->purpose('Create Order Tracking deals from won Module Registry records');

// Open Item 58: brands and categories come from iFixz's list, never invented codes.
Artisan::command('catalog:import-lookups {type : brands or categories} {file : CSV with a code,name header}', function () {
    $model = match ($this->argument('type')) {
        'brands' => Brand::class,
        'categories' => Category::class,
        default => null,
    };
    $handle = $model === null ? false : @fopen($this->argument('file'), 'r');
    if ($model === null || $handle === false) {
        $this->error($model === null ? 'Type must be brands or categories.' : 'Cannot read the file.');

        return 1;
    }

    $header = array_map(fn ($cell) => strtolower(trim((string) $cell, " \u{FEFF}")), fgetcsv($handle, escape: '') ?: []);
    $rows = [];
    $errors = [];
    $line = 1;
    while (($cells = fgetcsv($handle, escape: '')) !== false) {
        $line++;
        if ($cells === [null]) {
            continue;
        }
        $row = array_combine($header, array_slice(array_pad($cells, count($header), ''), 0, count($header)));
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $name = trim((string) ($row['name'] ?? ''));
        if (preg_match('/^[A-Z0-9]{1,3}$/', $code) !== 1 || $name === '' || mb_strlen($name) > 100) {
            $errors[] = "Line {$line}: needs a code of 1 to 3 letters or digits and a name of up to 100 characters.";
        } elseif (isset($rows[$code])) {
            $errors[] = "Line {$line}: code {$code} appears twice.";
        } else {
            $rows[$code] = $name;
        }
    }
    fclose($handle);

    if (! in_array('code', $header, true) || ! in_array('name', $header, true)) {
        $errors = ['The first line must be the header code,name.'];
    }
    if ($errors !== [] || $rows === []) {
        foreach ($errors ?: ['The file has no rows.'] as $error) {
            $this->error($error);
        }

        return 1;
    }

    // All rows or none, so a bad file never leaves half a list.
    DB::transaction(function () use ($model, $rows): void {
        foreach ($rows as $code => $name) {
            $model::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }
    });
    $this->info('Saved '.count($rows).' '.$this->argument('type').'.');

    return 0;
})->purpose('Add or update brands or categories from a CSV file');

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
