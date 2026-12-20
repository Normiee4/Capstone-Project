<?php

namespace App\Modules\ModuleRegistry\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Reads deal, client and supplier details from Bitrix24. Read only. */
class Bitrix24DealDetails
{
    /** Files hold private links and the others are bare ids, so none of them are copied. */
    private const TYPES = ['string', 'text', 'integer', 'double', 'money', 'date', 'datetime', 'boolean', 'enumeration', 'url', 'crm_currency'];

    /**
     * @param  list<string>  $dealIds
     * @return array<string, array<string, mixed>> values by field name, keyed by Bitrix24 deal id
     */
    public function fetch(array $dealIds): array
    {
        if ($dealIds === []) {
            return [];
        }

        $fields = array_filter(
            $this->get('crm.deal.fields'),
            static fn (array $field) => in_array($field['type'] ?? '', self::TYPES, true),
        );
        $details = [];

        // Bitrix24 returns at most 50 records per request.
        foreach (array_chunk($dealIds, 50) as $ids) {
            $deals = $this->list('crm.deal.list', ['@ID' => $ids], ['*', 'UF_*']);
            $companies = $this->clients('company', 4, array_column($deals, 'COMPANY_ID'));
            $contacts = $this->clients('contact', 3, array_column($deals, 'CONTACT_ID'));
            $agents = $this->agents(array_column($deals, 'ASSIGNED_BY_ID'));

            foreach ($deals as $deal) {
                $company = $companies[$deal['COMPANY_ID'] ?? ''] ?? [];
                $contact = $contacts[$deal['CONTACT_ID'] ?? ''] ?? [];
                $contactName = trim(($contact['NAME'] ?? '').' '.($contact['LAST_NAME'] ?? '')) ?: null;

                $details[(string) $deal['ID']] = [
                    'client_name' => ($company['TITLE'] ?? null) ?: $contactName,
                    'client_contact' => $contactName,
                    'client_phone' => $this->firstValue($company, 'PHONE') ?? $this->firstValue($contact, 'PHONE'),
                    'client_email' => $this->firstValue($company, 'EMAIL') ?? $this->firstValue($contact, 'EMAIL'),
                    'client_address' => $company['address'] ?? $contact['address'] ?? null,
                ] + (isset($agents[$deal['ASSIGNED_BY_ID'] ?? '']) ? ['sales_agent' => $agents[$deal['ASSIGNED_BY_ID']]] : [])
                    + $this->labelled($fields, $deal);
            }
        }

        return $details;
    }

    /**
     * Deal values named after their Bitrix24 label, so "Supplier PO Number" is supplier_po_number.
     * Several fields can share a label; the first filled one wins.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $deal
     * @return array<string, mixed>
     */
    private function labelled(array $fields, array $deal): array
    {
        $values = [];

        foreach ($fields as $code => $field) {
            $name = self::fieldName((string) ($field['listLabel'] ?? $field['title'] ?? ''));
            if ($name !== '') {
                $values[$name] ??= $this->value($field, $deal[$code] ?? null);
            }
        }

        return $values;
    }

    public static function fieldName(string $label): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower($label)), '_');
    }

    /** @param  array<string, mixed>  $field */
    private function value(array $field, mixed $raw): ?string
    {
        $options = array_column($field['items'] ?? [], 'VALUE', 'ID');

        $values = array_map(static fn ($value) => match ($field['type']) {
            'date', 'datetime' => substr((string) $value, 0, 10),
            'money' => Str::before((string) $value, '|'),
            'enumeration' => (string) ($options[$value] ?? ''),
            default => trim((string) $value),
        }, array_filter(is_array($raw) ? $raw : [$raw], 'is_scalar'));

        return implode(', ', array_filter($values, static fn (string $value) => $value !== '')) ?: null;
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<string, array<string, mixed>> keyed by id, with an "address" when there is one
     */
    private function clients(string $type, int $entityTypeId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        $clients = array_column(
            $this->list("crm.{$type}.list", ['@ID' => $ids], ['ID', 'TITLE', 'NAME', 'LAST_NAME', 'PHONE', 'EMAIL']),
            null,
            'ID',
        );

        // Addresses belong to the client's "requisite" (company details) record, entity type 8.
        $owners = array_column(
            $this->list('crm.requisite.list', ['ENTITY_TYPE_ID' => $entityTypeId, '@ENTITY_ID' => $ids], ['ID', 'ENTITY_ID']),
            'ENTITY_ID',
            'ID',
        );
        $addresses = $owners === [] ? [] : $this->list('crm.address.list', ['ENTITY_TYPE_ID' => 8, '@ENTITY_ID' => array_keys($owners)]);

        foreach ($addresses as $address) {
            $owner = $owners[$address['ENTITY_ID']] ?? null;
            $text = implode(', ', array_filter(array_map(
                static fn (string $part) => trim((string) ($address[$part] ?? '')),
                ['ADDRESS_1', 'ADDRESS_2', 'CITY', 'PROVINCE', 'POSTAL_CODE', 'COUNTRY'],
            )));

            if (isset($clients[$owner]) && $text !== '') {
                $clients[$owner]['address'] ??= $text;
            }
        }

        return $clients;
    }

    /**
     * Names of the deals' responsible people. The webhook needs the user_brief permission for this,
     * and without it the rest of the deal must still sync.
     *
     * @param  list<mixed>  $ids
     * @return array<string, string> keyed by user id
     */
    private function agents(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        try {
            $users = $this->list('user.get', ['ID' => $ids]);
        } catch (Throwable) {
            Log::warning('Bitrix24 sales agent names could not be read. Check that the webhook has the user_brief permission.');

            return [];
        }

        return array_filter(array_map(
            static fn (array $user) => trim(($user['NAME'] ?? '').' '.($user['LAST_NAME'] ?? '')),
            array_column($users, null, 'ID'),
        ));
    }

    /** @param  array<string, mixed>  $client */
    private function firstValue(array $client, string $key): ?string
    {
        return ($client[$key][0]['VALUE'] ?? null) ?: null;
    }

    /** @return list<array<string, mixed>> every page of a list method */
    private function list(string $method, array $filter, array $select = []): array
    {
        $rows = [];
        $start = 0;

        do {
            $response = $this->request($method, ['filter' => $filter, 'select' => $select, 'start' => $start]);
            $rows = [...$rows, ...$response['result']];
            $next = $response['next'] ?? null;
            $hasMore = is_numeric($next) && (int) $next > $start;
            $start = (int) $next;
        } while ($hasMore);

        return $rows;
    }

    private function get(string $method): array
    {
        return $this->request($method)['result'];
    }

    private function request(string $method, array $query = []): array
    {
        $webhookUrl = rtrim(trim((string) config('services.bitrix24.webhook_url')), '/');
        $response = Http::timeout(30)->get("{$webhookUrl}/{$method}", $query);

        if (! $response->successful() || ! is_array($response->json('result'))) {
            throw new RuntimeException("Bitrix24 {$method} read failed.");
        }

        return $response->json();
    }
}
