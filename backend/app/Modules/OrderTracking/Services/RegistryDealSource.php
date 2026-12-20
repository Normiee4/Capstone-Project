<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\Module;
use App\Models\ModuleRecord;
use App\Modules\ModuleRegistry\Services\ModuleSyncService;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Reads deals from the Module Registry records that supply Order Tracking. */
class RegistryDealSource implements DealSource
{
    private const DETAILS = ['client_name', 'client_contact', 'client_phone', 'client_email', 'client_address', 'sales_agent'];

    public function __construct(private readonly ModuleSyncService $sync) {}

    /** @return Builder<ModuleRecord> */
    public static function records(): Builder
    {
        return ModuleRecord::query()
            ->whereNotNull('external_id')
            ->where('status', '!=', 'archived')
            ->whereHas('module', fn (Builder $module) => $module
                ->where('creates_deals', true)
                ->where('status', 'active'));
    }

    public function fetchByBitrixDealId(string $bitrixDealId): array
    {
        $record = self::records()->where('external_id', $bitrixDealId)->orderBy('record_id')->first();
        if ($record === null) {
            throw new HttpException(503, 'This deal has no active record in the Module Registry.');
        }

        try {
            $this->sync->refreshRecord($record);
        } catch (RuntimeException $exception) {
            throw new HttpException(503, $exception->getMessage());
        }

        return $this->payload($record->fresh());
    }

    /** @return array<string, mixed> the canonical Lead CRM payload */
    public function payload(ModuleRecord $record): array
    {
        $value = static fn (string $key): mixed => Module::valueOf($record->payload, $key);
        $text = static fn (string $key): string => is_scalar($value($key)) ? trim((string) $value($key)) : '';
        $items = $value('items');

        return [
            'bitrix_deal_id' => $record->external_id,
            'deal_number' => $text('title'),
            'bitrix_client_ref' => $text('client_id'),
            'stage_name' => $text('stage'),
            'client_exists' => $text('client_id') !== '',
            'items' => is_array($items) ? $items : [],
        ] + array_combine(self::DETAILS, array_map(
            static fn (string $key): ?string => $text($key) === '' ? null : $text($key),
            self::DETAILS,
        ));
    }
}
