<?php

namespace App\Modules\Backup\Services;

use App\Modules\IAM\Services\AuditService;
use App\Modules\OrderTracking\Services\Bitrix24PollingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Whole-database backups as gzipped JSON lines: a header, one line per row, a footer.
 * Files live on the default disk, so FILESYSTEM_DISK=s3 moves them without code changes.
 */
class BackupService
{
    public const DIRECTORY = 'backups';

    private const SETTINGS = self::DIRECTORY.'/settings.json';

    private const ID_PATTERN = '/^backup_(\d{8}T\d{6}Z)_(manual|scheduled|pre-restore)_(\d+)_[a-z0-9]{6}$/';

    /** Live sessions, queues and secrets, plus audit history, which a restore must not rewind. */
    private const EXCLUDED = [
        'migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs',
        'personal_access_tokens', 'password_reset_tokens', 'invitation_tokens', 'audit_logs',
    ];

    public function __construct(private AuditService $audit) {}

    /** @return list<array{id: string, created_at: string, trigger: string, records: int, size: int}> */
    public function all(): array
    {
        return collect(Storage::files(self::DIRECTORY))
            ->map(fn (string $path) => $this->describe($path))
            ->filter()
            ->sortByDesc('id')
            ->values()
            ->all();
    }

    /** @return array{id: string, created_at: string, trigger: string, records: int, size: int} */
    public function create(string $trigger = 'manual'): array
    {
        return $this->exclusively(fn () => $this->dump($trigger));
    }

    /** @return array{id: string, created_at: string, trigger: string, records: int, size: int} the safety backup */
    public function restore(string $id): array
    {
        return $this->exclusively(function () use ($id): array {
            $file = $this->download($id);

            try {
                $this->verify($file);
                $safety = $this->dump('pre-restore');
                $this->load($file);
            } finally {
                @unlink($file);
            }

            // Otherwise the next poll skips deals imported after this backup was taken.
            Cache::forget(Bitrix24PollingService::LAST_SUCCESSFUL_KEY);
            $this->audit->log('backup.restored', null, ['backup' => $id, 'safety_backup' => $safety['id']]);

            return $safety;
        });
    }

    public function exists(string $id): bool
    {
        return preg_match(self::ID_PATTERN, $id) === 1 && Storage::exists($this->path($id));
    }

    /** @return array{frequency: string, time: string, timezone: string, retention_days: int}|null */
    public function settings(): ?array
    {
        return Storage::json(self::SETTINGS);
    }

    public function saveSettings(array $settings): void
    {
        throw_unless(Storage::put(self::SETTINGS, json_encode($settings)), RuntimeException::class, 'Could not save the backup schedule.');
        $this->audit->log('backup.schedule_updated', null, $settings);
    }

    /** Due when no scheduled backup exists since the last slot, so a missed run is caught up. */
    public function isDue(): bool
    {
        $settings = $this->settings();

        if ($settings === null) {
            return false;
        }

        $slot = CarbonImmutable::now($settings['timezone'])->setTimeFromTimeString($settings['time']);
        $slot = $slot->isFuture() ? $slot->subDay() : $slot;
        $since = $settings['frequency'] === 'weekly' ? $slot->subDays(6) : $slot;
        $latest = collect($this->all())->firstWhere('trigger', 'scheduled');

        return $latest === null || CarbonImmutable::parse($latest['created_at'])->lt($since);
    }

    public function runScheduled(): void
    {
        $this->create('scheduled');

        // Runs after a successful backup, so at least one always remains.
        $cutoff = now()->subDays($this->settings()['retention_days']);

        foreach ($this->all() as $backup) {
            if (CarbonImmutable::parse($backup['created_at'])->lt($cutoff)) {
                Storage::delete($this->path($backup['id']));
            }
        }
    }

    private function dump(string $trigger): array
    {
        $file = tempnam(sys_get_temp_dir(), 'backup');

        try {
            $rows = $this->write($file);
            $id = sprintf('backup_%s_%s_%d_%s', now()->utc()->format('Ymd\THis\Z'), $trigger, $rows, Str::lower(Str::random(6)));

            throw_unless(
                Storage::putFileAs(self::DIRECTORY, new File($file), basename($this->path($id))),
                RuntimeException::class,
                'Could not store the backup file.',
            );
        } finally {
            @unlink($file);
        }

        $this->audit->log('backup.created', null, ['backup' => $id]);

        return $this->describe($this->path($id));
    }

    private function write(string $file): int
    {
        $handle = gzopen($file, 'wb');
        $line = function (array $data) use ($handle): void {
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
            throw_unless(gzwrite($handle, $json) === strlen($json), RuntimeException::class, 'Could not write the backup file.');
        };

        try {
            // One transaction, so every table is read from the same moment.
            return DB::transaction(function () use ($line): int {
                $rows = 0;
                $line(['migrations' => $this->migrations()]);

                foreach ($this->tables() as $table) {
                    foreach (DB::table($table)->cursor() as $row) {
                        $line([$table, $row]);
                        $rows++;
                    }
                }

                $line(['rows' => $rows]);

                return $rows;
            });
        } finally {
            gzclose($handle);
        }
    }

    /** Reads the whole file before anything is deleted. */
    private function verify(string $file): void
    {
        $tables = array_flip($this->tables());
        $rows = 0;
        $footer = null;

        try {
            foreach ($this->lines($file) as $number => $line) {
                if ($number === 0) {
                    abort_unless(
                        ($line['migrations'] ?? null) === $this->migrations(),
                        422,
                        'This backup was made with a different database version and cannot be restored here.',
                    );
                } elseif (isset($line[0], $line[1], $tables[$line[0]])) {
                    $rows++;
                } else {
                    $footer = $line['rows'] ?? null;
                }
            }
        } catch (\JsonException) {
            $footer = null;
        }

        abort_unless($footer === $rows, 422, 'This backup file is incomplete or damaged.');
    }

    private function load(string $file): void
    {
        // Must wrap the transaction: SQLite ignores this setting inside one.
        Schema::withoutForeignKeyConstraints(fn () => DB::transaction(function () use ($file): void {
            foreach ($this->tables() as $table) {
                DB::table($table)->delete();
            }

            $table = null;
            $batch = [];
            $flush = function () use (&$table, &$batch): void {
                if ($batch !== []) {
                    DB::table($table)->insert($batch);
                    $batch = [];
                }
            };

            foreach ($this->lines($file) as $line) {
                if (! isset($line[0])) {
                    continue;
                }
                if ($line[0] !== $table || count($batch) === 200) {
                    $flush();
                    $table = $line[0];
                }
                $batch[] = $line[1];
            }

            $flush();
        }));
    }

    private function lines(string $file): \Generator
    {
        $handle = gzopen($file, 'rb');

        try {
            while (($line = gzgets($handle)) !== false) {
                yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            gzclose($handle);
        }
    }

    private function download(string $id): string
    {
        $file = tempnam(sys_get_temp_dir(), 'restore');
        $stream = Storage::readStream($this->path($id));

        if (! is_resource($stream) || file_put_contents($file, $stream) === false) {
            @unlink($file);

            throw new RuntimeException('Could not read the backup file.');
        }

        fclose($stream);

        return $file;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_values(array_diff(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            self::EXCLUDED,
        ));
    }

    /** @return list<string> */
    private function migrations(): array
    {
        return DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
    }

    private function path(string $id): string
    {
        return self::DIRECTORY."/{$id}.jsonl.gz";
    }

    private function describe(string $path): ?array
    {
        $id = basename($path, '.jsonl.gz');

        if (! preg_match(self::ID_PATTERN, $id, $match)) {
            return null;
        }

        return [
            'id' => $id,
            'created_at' => CarbonImmutable::createFromFormat('Ymd\THis\Z', $match[1], 'UTC')->toIso8601String(),
            'trigger' => $match[2],
            'records' => (int) $match[3],
            'size' => Storage::size($path),
        ];
    }

    private function exclusively(callable $callback): array
    {
        $lock = Cache::lock('database-backup', 900);
        abort_unless($lock->get(), 409, 'Another backup or restore is already running.');
        set_time_limit(900);

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }
}
