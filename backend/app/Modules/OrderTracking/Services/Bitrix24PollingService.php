<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class Bitrix24PollingService
{
    private const LAST_SUCCESSFUL_KEY = 'order-tracking:bitrix24:last-successful-poll-at';

    public function __construct(
        private readonly DealSource $dealSource,
        private readonly DealImportService $dealImportService,
    ) {
    }

    public function poll(): void
    {
        $webhookUrl = trim((string) config('services.bitrix24.webhook_url'));
        $importFromValue = trim((string) config('services.bitrix24.import_from'));

        if ($webhookUrl === '' || $importFromValue === '') {
            return;
        }

        try {
            $importFrom = CarbonImmutable::parse($importFromValue);
        } catch (Throwable) {
            return;
        }

        $cutoff = $importFrom;
        $lastSuccessful = Cache::get(self::LAST_SUCCESSFUL_KEY);
        if (is_string($lastSuccessful) && trim($lastSuccessful) !== '') {
            try {
                $overlapMinutes = max(0, (int) config('services.bitrix24.overlap_minutes', 5));
                $overlapped = CarbonImmutable::parse($lastSuccessful)->subMinutes($overlapMinutes);
                $cutoff = $overlapped->max($importFrom);
            } catch (Throwable) {
                $cutoff = $importFrom;
            }
        }

        $historyItems = [];
        $start = null;
        $pollStartedAt = CarbonImmutable::now();

        do {
            $params = [
                'entityTypeId' => 2,
                'filter' => [
                    'STAGE_ID' => 'WON',
                    '>=CREATED_TIME' => $cutoff->toIso8601String(),
                ],
            ];

            if ($start !== null) {
                $params['start'] = $start;
            }

            try {
                $response = Http::get(rtrim($webhookUrl, '/').'/crm.stagehistory.list', $params);
            } catch (Throwable) {
                Log::warning('Bitrix24 stage history read request failed.');
                return;
            }

            if (!$response->successful()) {
                Log::warning('Bitrix24 stage history read request failed.');
                return;
            }

            $result = $response->json('result');
            if (!is_array($result)) {
                Log::warning('Bitrix24 stage history response was invalid.');
                return;
            }

            $items = $result['items'] ?? [];
            if (!is_array($items)) {
                Log::warning('Bitrix24 stage history response was invalid.');
                return;
            }

            foreach ($items as $item) {
                if (is_array($item)) {
                    $historyItems[] = $item;
                }
            }

            $next = $response->json('next');
            if (is_numeric($next)) {
                $nextStart = (int) $next;
                if ($nextStart <= ($start ?? 0) || $nextStart === $start) {
                    break;
                }
                $start = $nextStart;
            } else {
                break;
            }
        } while (true);

        $historySucceeded = true;
        $seenDealIds = [];

        foreach ($historyItems as $item) {
            $dealId = $item['OWNER_ID'] ?? null;
            $createdTime = $item['CREATED_TIME'] ?? null;

            if (!is_numeric($dealId) && !is_string($dealId)) {
                continue;
            }
            if (!is_string($createdTime) || trim($createdTime) === '') {
                continue;
            }

            try {
                $wonAt = CarbonImmutable::parse($createdTime);
            } catch (Throwable) {
                continue;
            }

            if ($wonAt->lt($importFrom) || $wonAt->lt($cutoff)) {
                continue;
            }

            $dealId = (string) $dealId;
            if ($dealId === '' || isset($seenDealIds[$dealId])) {
                continue;
            }
            $seenDealIds[$dealId] = true;

            if (Deal::query()->where('bitrix_deal_id', $dealId)->exists()) {
                continue;
            }

            try {
                $payload = $this->dealSource->fetchByBitrixDealId($dealId);
                $this->dealImportService->import($payload);
            } catch (Throwable $exception) {
                $historySucceeded = false;
                Log::warning('Bitrix24 deal processing failed.', [
                    'deal_id' => $dealId,
                    'exception' => $exception::class,
                ]);
                continue;
            }
        }

        if ($historySucceeded) {
            Cache::put(self::LAST_SUCCESSFUL_KEY, $pollStartedAt->toIso8601String());
        }
    }
}
