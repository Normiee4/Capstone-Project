<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Brand;
use App\Models\OrderTracking\Category;
use App\Models\OrderTracking\PaymentMode;
use App\Models\OrderTracking\PaymentTerm;
use App\Models\OrderTracking\VatType;
use App\Models\OrderTracking\WithholdingRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LookupController extends Controller
{
    public function show(Request $request, string $type): JsonResponse
    {
        $types = [
            'payment-modes',
            'payment-terms',
            'vat-types',
            'withholding-rates',
            'brands',
            'categories',
        ];

        if (! in_array($type, $types, true)) {
            abort(404);
        }

        if ($type === 'payment-terms') {
            $validated = $request->validate([
                'kind' => ['required', 'string', Rule::in(['supplier', 'client'])],
            ]);

            $rows = PaymentTerm::query()
                ->where('is_active', true)
                ->where('type', $validated['kind'])
                ->orderBy('name')
                ->get()
                ->map(fn (PaymentTerm $term): array => [
                    'id' => $term->getKey(),
                    'name' => $term->name,
                    'type' => $term->type,
                    'days' => $term->days,
                    'is_active' => $term->is_active,
                ]);

            return response()->json(['data' => $rows]);
        }

        $model = match ($type) {
            'payment-modes' => PaymentMode::class,
            'vat-types' => VatType::class,
            'withholding-rates' => WithholdingRate::class,
            'brands' => Brand::class,
            'categories' => Category::class,
        };

        $rows = $model::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($row): array => [
                'id' => $row->getKey(),
                'name' => $row->name,
                ...(in_array($type, ['brands', 'categories'], true) ? ['code' => $row->code] : []),
                'is_active' => $row->is_active,
            ]);

        return response()->json(['data' => $rows]);
    }
}
