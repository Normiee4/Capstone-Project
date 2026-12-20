<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\ImportFailure;
use App\Models\OrderTracking\StageEvent;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CheckFailure;
use App\Modules\OrderTracking\Chain\ClientRecord;
use App\Modules\OrderTracking\Chain\DealStage as DealStageCheck;
use App\Modules\OrderTracking\Chain\DuplicateDeal;
use App\Modules\OrderTracking\Chain\ItemLines;
use App\Modules\OrderTracking\Chain\RequiredFields;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

class DealImportService
{
    private const STAGES = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    /** Copied to the deal once, with the length each column can hold. */
    private const CLIENT_DETAILS = [
        'client_name' => 255,
        'client_contact' => 255,
        'client_phone' => 255,
        'client_email' => 255,
        'client_address' => 500,
        'sales_agent' => 255,
    ];

    public function __construct(private readonly DealSource $dealSource) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string|null>
     */
    public static function clientDetails(array $payload): array
    {
        $details = [];
        foreach (self::CLIENT_DETAILS as $key => $length) {
            $value = $payload[$key] ?? null;
            $details[$key] = is_string($value) ? mb_substr($value, 0, $length) : null;
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function import(array $payload): Deal|ImportFailure
    {
        $canonicalPayload = $this->canonicalPayload($payload);
        $bitrixDealId = $canonicalPayload['bitrix_deal_id'] ?? null;

        if (! is_string($bitrixDealId) || trim($bitrixDealId) === '') {
            throw new InvalidArgumentException('bitrix_deal_id is required and must be a non-empty string.');
        }

        try {
            return DB::transaction(fn () => $this->attemptImport($canonicalPayload));
        } catch (QueryException $exception) {
            if (! $this->isDealUniqueConstraint($exception)) {
                throw $exception;
            }

            return DB::transaction(fn () => $this->recordFailure(
                new CheckFailure('DuplicateDeal', 'The deal number or Bitrix24 deal id is already imported.'),
                $canonicalPayload,
            ));
        }
    }

    public function retry(ImportFailure $failure): Deal|ImportFailure
    {
        $canonicalPayload = null;

        try {
            return DB::transaction(function () use ($failure, &$canonicalPayload): Deal|ImportFailure {
                $lockedFailure = ImportFailure::query()
                    ->lockForUpdate()
                    ->findOrFail($failure->getKey());

                if ($lockedFailure->status !== 'needs_fixing') {
                    return $lockedFailure;
                }

                $sourcePayload = $this->dealSource->fetchByBitrixDealId($lockedFailure->bitrix_deal_id);
                if (($sourcePayload['bitrix_deal_id'] ?? null) !== $lockedFailure->bitrix_deal_id) {
                    throw new UnexpectedValueException('Deal source returned a different Bitrix24 deal id.');
                }
                $canonicalPayload = $this->canonicalPayload($sourcePayload);

                $checkFailure = $this->firstFailure($canonicalPayload);
                if ($checkFailure !== null) {
                    return $this->recordFailure($checkFailure, $canonicalPayload, $lockedFailure);
                }

                $deal = $this->createDeal($canonicalPayload);

                $lockedFailure->update([
                    'deal_number' => $canonicalPayload['deal_number'] ?? $lockedFailure->deal_number,
                    'status' => 'resolved',
                    'attempts' => $lockedFailure->attempts + 1,
                    'last_attempt_at' => now(),
                ]);

                $this->recordImported($deal, $canonicalPayload);

                return $deal;
            });
        } catch (QueryException $exception) {
            if (! $this->isDealUniqueConstraint($exception)) {
                throw $exception;
            }

            $canonicalPayload ??= $this->canonicalPayload([
                'bitrix_deal_id' => $failure->bitrix_deal_id,
                'deal_number' => $failure->deal_number,
            ]);

            return DB::transaction(function () use ($failure, $canonicalPayload): ImportFailure {
                $lockedFailure = ImportFailure::query()
                    ->lockForUpdate()
                    ->findOrFail($failure->getKey());

                if ($lockedFailure->status !== 'needs_fixing') {
                    return $lockedFailure;
                }

                return $this->recordFailure(
                    new CheckFailure('DuplicateDeal', 'The deal number or Bitrix24 deal id is already imported.'),
                    $canonicalPayload,
                    $lockedFailure,
                );
            });
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function canonicalPayload(array $payload): array
    {
        $canonicalKeys = [
            'bitrix_deal_id',
            'deal_number',
            'bitrix_client_ref',
            'stage_name',
            'client_exists',
            'items',
            ...array_keys(self::CLIENT_DETAILS),
        ];
        $canonicalPayload = array_intersect_key($payload, array_flip($canonicalKeys));

        if (isset($canonicalPayload['items']) && is_array($canonicalPayload['items'])) {
            $canonicalPayload['items'] = array_map(
                static fn ($item) => is_array($item)
                    ? array_intersect_key($item, array_flip(['product_name', 'quantity', 'unit_price']))
                    : $item,
                $canonicalPayload['items'],
            );
        }

        return $canonicalPayload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function attemptImport(array $payload): Deal|ImportFailure
    {
        $checkFailure = $this->firstFailure($payload);
        if ($checkFailure !== null) {
            return $this->recordFailure($checkFailure, $payload);
        }

        $deal = $this->createDeal($payload);
        $this->recordImported($deal, $payload);

        return $deal;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function firstFailure(array $payload): ?CheckFailure
    {
        $requiredFailure = (new ChainRunner([new RequiredFields]))->run($payload);
        if ($requiredFailure !== null) {
            return $requiredFailure;
        }
        if (mb_strlen((string) $payload['deal_number']) > 100 || mb_strlen((string) $payload['bitrix_client_ref']) > 100) {
            return new CheckFailure('RequiredFields', 'The deal number and client reference can have at most 100 characters.');
        }

        $bitrixDealId = $payload['bitrix_deal_id'] ?? null;
        if (is_string($bitrixDealId) && $bitrixDealId !== ''
            && Deal::query()->where('bitrix_deal_id', $bitrixDealId)->exists()) {
            return new CheckFailure('DuplicateDeal', 'The Bitrix24 deal id is already imported.');
        }

        $remainingChecks = new ChainRunner([
            new DuplicateDeal,
            new DealStageCheck,
            new ClientRecord,
            new ItemLines,
        ]);
        $checkFailure = $remainingChecks->run($payload);

        if ($checkFailure !== null
            && ! ($checkFailure->checkName === 'ItemLines'
                && $checkFailure->reason === ItemLines::PRODUCT_NAME_REASON)) {
            return $checkFailure;
        }

        foreach ($payload['items'] as $item) {
            if (! is_array($item)
                || ! is_string($item['product_name'] ?? null)
                || trim($item['product_name']) === '') {
                return new CheckFailure(
                    'ItemLines',
                    ItemLines::PRODUCT_NAME_REASON,
                );
            }

            $quantity = $item['quantity'] ?? null;
            if (! is_numeric($quantity)
                || ! is_finite((float) $quantity)
                || floor((float) $quantity) !== (float) $quantity) {
                return new CheckFailure(
                    'ItemLines',
                    'Item quantity must be a whole number above zero.',
                );
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createDeal(array $payload): Deal
    {
        $now = now();
        $deal = Deal::create([
            'deal_number' => TextSanitizer::sanitize((string) $payload['deal_number']),
            'bitrix_deal_id' => $payload['bitrix_deal_id'] ?? null,
            'bitrix_client_ref' => (string) $payload['bitrix_client_ref'],
            'status' => 'active',
            'imported_at' => $now,
            ...self::clientDetails($payload),
        ]);

        foreach ($payload['items'] as $item) {
            $deal->items()->create([
                'product_name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }

        foreach (self::STAGES as $stage) {
            $status = match ($stage) {
                'lead_crm' => 'done',
                'accounting' => 'in_progress',
                default => 'not_started',
            };

            DealStage::create([
                'deal_id' => $deal->deal_id,
                'stage' => $stage,
                'status' => $status,
                'started_at' => $stage === 'accounting' ? $now : null,
                'completed_at' => $stage === 'lead_crm' ? $now : null,
            ]);
        }

        return $deal;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordImported(Deal $deal, array $payload): void
    {
        $this->resolveOpenFailures($payload['bitrix_deal_id'], $deal->deal_number);

        $stage = $deal->stages()->where('stage', 'lead_crm')->firstOrFail();
        $eventPayload = [
            'bitrix_deal_id' => $payload['bitrix_deal_id'] ?? null,
            'deal_number' => $deal->deal_number,
        ];

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'lead_crm',
            'event_type' => 'deal.imported',
            'payload' => $eventPayload,
        ]);

        DB::afterCommit(function () use ($deal, $stage, $eventPayload): void {
            event(new TrackingActionCompleted($deal, 'lead_crm', null, 'deal.imported', $eventPayload));
            event(new DealStageCompleted($deal, $stage, null, 'deal.imported', $eventPayload));
        });
    }

    private function resolveOpenFailures(string $bitrixDealId, string $dealNumber): void
    {
        $failures = ImportFailure::query()
            ->where('bitrix_deal_id', $bitrixDealId)
            ->where('status', 'needs_fixing')
            ->lockForUpdate()
            ->get();

        foreach ($failures as $failure) {
            $failure->update([
                'deal_number' => $dealNumber,
                'status' => 'resolved',
                'attempts' => $failure->attempts + 1,
                'last_attempt_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordFailure(
        CheckFailure $checkFailure,
        array $payload,
        ?ImportFailure $existingFailure = null,
    ): ImportFailure {
        $bitrixDealId = $payload['bitrix_deal_id'] ?? null;
        if (! is_string($bitrixDealId) || $bitrixDealId === '') {
            throw new RuntimeException('A Bitrix24 deal id is required to persist an import failure.');
        }
        if (isset($payload['deal_number'])) {
            $payload['deal_number'] = mb_substr((string) $payload['deal_number'], 0, 100);
        }

        $failure = $existingFailure ?? ImportFailure::query()
            ->where('bitrix_deal_id', $bitrixDealId)
            ->where('status', 'needs_fixing')
            ->lockForUpdate()
            ->first();

        if ($failure === null) {
            $failure = ImportFailure::create([
                'bitrix_deal_id' => $bitrixDealId,
                'deal_number' => $payload['deal_number'] ?? null,
                'failed_check' => $checkFailure->checkName,
                'reason' => $checkFailure->reason,
                'status' => 'needs_fixing',
                'attempts' => 1,
                'last_attempt_at' => now(),
            ]);
        } else {
            $failure->update([
                'deal_number' => $payload['deal_number'] ?? $failure->deal_number,
                'failed_check' => $checkFailure->checkName,
                'reason' => $checkFailure->reason,
                'status' => 'needs_fixing',
                'attempts' => $failure->attempts + 1,
                'last_attempt_at' => now(),
            ]);
        }

        $eventPayload = [
            'bitrix_deal_id' => $bitrixDealId,
            'deal_number' => $payload['deal_number'] ?? null,
            'import_failure_id' => $failure->import_failure_id,
            'check_name' => $checkFailure->checkName,
            'reason' => $checkFailure->reason,
        ];

        StageEvent::create([
            'deal_id' => null,
            'stage' => 'lead_crm',
            'event_type' => 'check.failed',
            'payload' => $eventPayload,
        ]);

        DB::afterCommit(function () use ($eventPayload): void {
            event(new TrackingActionCompleted(null, 'lead_crm', null, 'check.failed', $eventPayload));
        });

        return $failure;
    }

    private function isDealUniqueConstraint(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'deals.bitrix_deal_id')
            || str_contains($message, 'deals.deal_number')
            || str_contains($message, 'deals_bitrix_deal_id_unique')
            || str_contains($message, 'deals_deal_number_unique');
    }
}
