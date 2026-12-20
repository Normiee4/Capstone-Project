<?php

namespace App\Modules\ModuleRegistry\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Reads one Bitrix24 account through its inbound webhook. Read only. */
class Bitrix24Client
{
    private string $webhookUrl;

    public function __construct(string $webhookUrl)
    {
        $this->webhookUrl = rtrim(trim($webhookUrl), '/');
    }

    /** The URL carries the token, so only https is accepted. */
    public static function isWebhook(mixed $url): bool
    {
        return is_string($url) && preg_match('~^https://[^/]+/rest/\d+/[^/]+/?$~', trim($url)) === 1;
    }

    /** @return array<string, mixed> the whole response */
    public function request(string $method, array $query = []): array
    {
        try {
            $response = Http::timeout(30)->get("{$this->webhookUrl}/{$method}", $query);
        } catch (Throwable) {
            // The original message contains the URL.
            throw new RuntimeException("Bitrix24 {$method} read failed.");
        }

        if (! $response->successful() || ! is_array($response->json('result'))) {
            throw new RuntimeException("Bitrix24 {$method} read failed.");
        }

        return $response->json();
    }

    /** @return list<array<string, mixed>> the rows of every page */
    public function list(string $method, array $query, string $rowsKey = 'result'): array
    {
        $rows = [];
        $start = 0;

        do {
            $response = $this->request($method, $query + ['start' => $start]);
            $page = data_get($response, $rowsKey);
            if (! is_array($page)) {
                throw new RuntimeException("Bitrix24 {$method} read failed.");
            }
            $rows = [...$rows, ...$page];
            $next = $response['next'] ?? null;
            $hasMore = is_numeric($next) && (int) $next > $start;
            $start = (int) $next;
        } while ($hasMore);

        return $rows;
    }

    /** @return list<string> ids of the deals won at or after the given moment */
    public function wonDealIds(CarbonImmutable $from): array
    {
        $history = $this->list('crm.stagehistory.list', [
            'entityTypeId' => 2,
            'filter' => ['STAGE_ID' => 'WON', '>=CREATED_TIME' => $from->toIso8601String()],
        ], 'result.items');

        return collect($history)
            ->filter(static fn (array $item) => filled($item['OWNER_ID'] ?? null)
                && filled($item['CREATED_TIME'] ?? null)
                && CarbonImmutable::parse($item['CREATED_TIME'])->gte($from))
            ->map(static fn (array $item) => (string) $item['OWNER_ID'])
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<array{product_name: string, quantity: int|float, unit_price: string}> */
    public function productRows(string $dealId): array
    {
        return array_map(static function (array $row): array {
            $quantity = (float) ($row['QUANTITY'] ?? 1);

            return [
                'product_name' => (string) ($row['PRODUCT_NAME'] ?? ''),
                'quantity' => floor($quantity) === $quantity ? (int) $quantity : $quantity,
                'unit_price' => number_format((float) ($row['PRICE'] ?? 0), 2, '.', ''),
            ];
        }, $this->request('crm.deal.productrows.get', ['id' => $dealId])['result']);
    }
}
