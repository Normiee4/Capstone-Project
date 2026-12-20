<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

class SupplierService
{
    private const MAX_ATTEMPTS = 5;

    public function search(array $filters): LengthAwarePaginator
    {
        return Supplier::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query
                ->where(fn (Builder $match) => $match
                    ->where('supplier_code', 'like', '%'.$q.'%')
                    ->orWhere('name', 'like', '%'.$q.'%')))
            ->orderBy('name')
            ->orderBy('supplier_id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function create(array $data): Supplier
    {
        // If someone else takes the same code first, the unique index refuses
        // this insert and the next number is tried.
        for ($attempt = 1; ; $attempt++) {
            $supplier = new Supplier($data);
            $supplier->supplier_code = $this->nextSupplierCode();

            try {
                $supplier->save();

                return $supplier;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    private function nextSupplierCode(): string
    {
        $highest = (string) Supplier::query()->max('supplier_code');

        return 'SU'.str_pad((string) ((int) substr($highest, 2) + 1), 8, '0', STR_PAD_LEFT);
    }
}
