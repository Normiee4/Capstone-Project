<?php

namespace App\Modules\OrderTracking\Chain;

use App\Models\OrderTracking\ItemSerial;

class SerialUnique implements Handler
{
    public function handle(array $payload): CheckFailure|CheckWarning|null
    {
        $requestSerials = [];

        foreach (($payload['items'] ?? []) as $item) {
            $serials = $item['serials'] ?? [];
            if (! is_array($serials)) {
                continue;
            }

            $quantity = (int) $item['quantity'];
            if (count($serials) > $quantity) {
                return new CheckFailure('SerialUnique', 'Serial count cannot exceed the received quantity.');
            }

            foreach ($serials as $serial) {
                $serial = is_string($serial) ? trim($serial) : '';
                if ($serial === '') {
                    continue;
                }
                if (isset($requestSerials[$serial])) {
                    return new CheckFailure('SerialUnique', 'Serial numbers must be unique within the receiving request.');
                }

                $requestSerials[$serial] = true;

                $usedElsewhere = ItemSerial::query()
                    ->where('serial_number', $serial)
                    ->when($payload['rr_id'] ?? null, fn ($query, $rrId) => $query
                        ->whereHas('receivingReportItem', fn ($row) => $row->where('rr_id', '!=', $rrId)))
                    ->exists();
                if ($usedElsewhere) {
                    return new CheckFailure('SerialUnique', 'The serial number already exists.');
                }
            }
        }

        return null;
    }
}
