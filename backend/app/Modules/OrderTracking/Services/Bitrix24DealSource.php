<?php

namespace App\Modules\OrderTracking\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Bitrix24DealSource implements DealSource
{
    public function fetchByBitrixDealId(string $bitrixDealId): array
    {
        $webhookUrl = trim((string) config('services.bitrix24.webhook_url'));
        if ($webhookUrl === '') {
            throw new RuntimeException('Bitrix24 is not configured.');
        }
        $webhookUrl = rtrim($webhookUrl, '/');

        $dealResponse = $this->get($webhookUrl.'/crm.deal.get', ['id' => $bitrixDealId]);
        $deal = $dealResponse->json('result');
        if (!is_array($deal)) {
            throw new RuntimeException('Bitrix24 deal read failed.');
        }

        $rowsResponse = $this->get($webhookUrl.'/crm.deal.productrows.get', ['id' => $bitrixDealId]);
        $rows = $rowsResponse->json('result');
        if (!is_array($rows)) {
            throw new RuntimeException('Bitrix24 product rows read failed.');
        }

        $companyId = $this->unsetForBitrixZero($deal['COMPANY_ID'] ?? null);
        $contactId = $this->unsetForBitrixZero($deal['CONTACT_ID'] ?? null);
        $clientRef = $companyId ?? $contactId ?? '';

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $quantity = $row['QUANTITY'] ?? 1;
            if (is_numeric($quantity)) {
                $numericQuantity = (float) $quantity;
                $quantity = floor($numericQuantity) === $numericQuantity
                    ? (int) $numericQuantity
                    : $numericQuantity;
            }

            $price = $row['PRICE'] ?? 0;
            $unitPrice = is_numeric($price)
                ? number_format((float) $price, 2, '.', '')
                : '0.00';

            $items[] = [
                'product_name' => (string) ($row['PRODUCT_NAME'] ?? ''),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ];
        }

        return [
            'bitrix_deal_id' => (string) ($deal['ID'] ?? $bitrixDealId),
            'deal_number' => (string) ($deal['TITLE'] ?? ''),
            'bitrix_client_ref' => (string) $clientRef,
            'stage_name' => 'Deal won',
            'client_exists' => $clientRef !== '',
            'items' => $items,
        ];
    }

    private function get(string $url, array $query): Response
    {
        try {
            $response = Http::get($url, $query);
        } catch (\Throwable) {
            throw new RuntimeException('Bitrix24 read request failed.');
        }

        if (!$response->successful()) {
            throw new RuntimeException('Bitrix24 read request failed.');
        }

        return $response;
    }

    private function unsetForBitrixZero(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $stringValue = trim((string) $value);
        if ($stringValue === '' || $stringValue === '0') {
            return null;
        }

        return $stringValue;
    }
}
