<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\PaymentTerm;
use App\Models\OrderTracking\Supplier;
use App\Modules\OrderTracking\Services\CatalogAccess;
use App\Modules\OrderTracking\Services\SupplierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    use PaginatesJson;

    public function __construct(private readonly SupplierService $supplierService) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless(CatalogAccess::canRead($request->user()), 403);

        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated($this->supplierService->search($filters), $this->shape(...));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(CatalogAccess::canWrite($request->user()), 403);

        $supplier = $this->supplierService->create($request->validate([
            ...$this->optionalRules(),
            'name' => ['required', 'string', 'max:255'],
        ]));

        return response()->json($this->shape($supplier), 201);
    }

    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        abort_unless(CatalogAccess::canWrite($request->user()), 403);

        $supplier->update($request->validate([
            ...$this->optionalRules(),
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ]));

        return response()->json($this->shape($supplier));
    }

    private function optionalRules(): array
    {
        return [
            'address_1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:50'],
            'contact_person_1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_person_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'tin' => ['sometimes', 'nullable', 'string', 'max:50'],
            'default_payment_term_id' => ['sometimes', 'nullable', 'integer', PaymentTerm::activeSupplierTermRule()],
            'default_ewt' => ['sometimes', 'boolean'],
        ];
    }

    private function shape(Supplier $supplier): array
    {
        return [
            'supplier_id' => $supplier->supplier_id,
            'supplier_code' => $supplier->supplier_code,
            'name' => $supplier->name,
            'address_1' => $supplier->address_1,
            'address_2' => $supplier->address_2,
            'phone' => $supplier->phone,
            'mobile' => $supplier->mobile,
            'contact_person_1' => $supplier->contact_person_1,
            'contact_person_2' => $supplier->contact_person_2,
            'email' => $supplier->email,
            'tin' => $supplier->tin,
            'default_payment_term_id' => $supplier->default_payment_term_id,
            'default_ewt' => $supplier->default_ewt,
        ];
    }
}
