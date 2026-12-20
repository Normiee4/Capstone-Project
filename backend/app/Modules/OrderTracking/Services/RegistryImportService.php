<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\ModuleRecord;
use App\Models\OrderTracking\Deal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Turns won Module Registry records into deals. */
class RegistryImportService
{
    public function __construct(
        private readonly RegistryDealSource $source,
        private readonly DealImportService $importer,
    ) {}

    /** @return int number of deals created */
    public function importPending(): int
    {
        $this->fillOldDeals();
        $created = 0;

        RegistryDealSource::records()
            ->whereNotExists(fn (Builder $deals) => $deals->from('deals')
                ->whereColumn('deals.bitrix_deal_id', 'module_records.external_id'))
            // A failed record waits until somebody changes it.
            ->whereNotExists(fn (Builder $failures) => $failures->from('import_failures')
                ->whereColumn('import_failures.bitrix_deal_id', 'module_records.external_id')
                ->where('import_failures.status', 'needs_fixing')
                ->whereColumn('import_failures.last_attempt_at', '>=', 'module_records.updated_at'))
            ->eachById(function (ModuleRecord $record) use (&$created): void {
                $payload = $this->source->payload($record);
                if (! TextSanitizer::equals($payload['stage_name'], 'Deal won')) {
                    return;
                }

                try {
                    $created += (int) ($this->importer->import($payload) instanceof Deal);
                } catch (Throwable $exception) {
                    // One broken record must not stop the others.
                    Log::warning('A registry record could not be imported as a deal.', [
                        'record_id' => $record->record_id,
                        'exception' => $exception::class,
                    ]);
                }
            }, 200, 'record_id');

        return $created;
    }

    /** Deals imported before client details existed get them once, from their record. */
    private function fillOldDeals(): void
    {
        RegistryDealSource::records()
            ->whereExists(fn (Builder $deals) => $deals->from('deals')
                ->whereColumn('deals.bitrix_deal_id', 'module_records.external_id')
                ->whereNull('deals.client_name'))
            ->eachById(function (ModuleRecord $record): void {
                $details = DealImportService::clientDetails($this->source->payload($record));
                if ($details['client_name'] !== null) {
                    Deal::where('bitrix_deal_id', $record->external_id)->whereNull('client_name')->first()?->update($details);
                }
            }, 200, 'record_id');
    }
}
