<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Delivery;
use App\Models\User;
use App\Modules\OrderTracking\Services\CsvDownload;
use App\Modules\OrderTracking\Services\DeliveryService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly DeliveryService $deliveryService,
    ) {}

    public function schedule(Request $request, Deal $deal): JsonResponse
    {
        $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'schedule_date' => ['required', 'date_format:Y-m-d'],
            'slot' => ['required', 'in:AM,PM'],
            'address' => ['required', 'string', 'max:500'],
            'personnel' => ['required', 'array', 'min:1', 'max:10'],
            'personnel.*' => ['required', 'string', 'max:100'],
            'box_count' => ['nullable', 'integer', 'min:1', 'max:999'],
            'vehicle_type' => ['nullable', 'string', 'max:50'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->deliveryService->schedule($deal, $actor, $validated);

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result, 201);
    }

    public function confirm(Request $request, Delivery $delivery): JsonResponse
    {
        $deal = $delivery->deal()->firstOrFail();
        $this->authorizeStage($request, $deal);

        $validated = $request->validate([
            'cod_collected_amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'proof_photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $result = $this->deliveryService->confirm($delivery, $actor, $validated, $request->file('proof_photo'));

        if (array_key_exists('failure', $result)) {
            return response()->json($result['failure'], 422);
        }

        return response()->json($result);
    }

    public function board(Request $request): JsonResponse|Response
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'format' => ['nullable', Rule::in(['json', 'csv'])],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $rows = Delivery::query()
            ->with(['deal', 'invoice.paymentMode'])
            ->whereDate('schedule_date', $validated['date'])
            ->whereIn('deal_id', Deal::scopeVisibleTo(Deal::query(), $actor)->select('deal_id'))
            ->orderBy('slot')
            ->orderBy('delivery_id')
            ->get()
            ->map(fn (Delivery $delivery): array => [
                'delivery_id' => $delivery->delivery_id,
                'deal_id' => $delivery->deal_id,
                'deal_number' => $delivery->deal->deal_number,
                'client_name' => $delivery->deal->client_name,
                'address' => $delivery->address,
                'sales_agent' => $delivery->deal->sales_agent,
                'payment_mode' => $delivery->invoice?->paymentMode?->name,
                'document_type' => $delivery->invoice?->document_type,
                'invoice_number' => $delivery->invoice?->invoice_number,
                'si_date' => $delivery->invoice?->si_date?->format('Y-m-d'),
                'schedule_date' => $delivery->schedule_date->format('Y-m-d'),
                'slot' => $delivery->slot,
                'box_count' => $delivery->box_count,
                'personnel' => $delivery->personnel,
                'vehicle_type' => $delivery->vehicle_type,
                'remarks' => $delivery->remarks,
                'status' => $delivery->status,
                'delivered_at' => $delivery->delivered_at?->format('Y-m-d H:i:s'),
                'has_proof_photo' => $delivery->proof_photo_path !== null,
            ]);

        if (($validated['format'] ?? 'json') === 'csv') {
            return CsvDownload::make("delivery-board-{$validated['date']}.csv", $rows->all());
        }

        return response()->json(['date' => $validated['date'], 'data' => $rows]);
    }

    public function stickers(Deal $deal): JsonResponse
    {
        $delivery = Delivery::query()->with('invoice')->where('deal_id', $deal->deal_id)->firstOrFail();

        return response()->json([
            'delivery_id' => $delivery->delivery_id,
            'deal_number' => $deal->deal_number,
            'box_count' => $delivery->box_count,
            'stickers' => array_map(fn (int $n): array => [
                'sequence' => $n,
                'box' => "{$n}/{$delivery->box_count}",
                'delivery_id' => $delivery->delivery_id,
                'to' => $deal->client_name,
                'where' => $delivery->address,
                'invoice_number' => $delivery->invoice?->invoice_number,
                'document_type' => $delivery->invoice?->document_type,
                'from' => $deal->sales_agent,
            ], range(1, $delivery->box_count)),
        ]);
    }

    public function proofPhoto(Deal $deal): StreamedResponse
    {
        $path = Delivery::query()->where('deal_id', $deal->deal_id)->value('proof_photo_path');
        abort_if($path === null, 404);

        return Storage::disk('local')->response($path);
    }

    private function authorizeStage(Request $request, Deal $deal): void
    {
        $deliveryStage = $deal->stages()
            ->where('stage', 'delivery')
            ->firstOrFail();

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_ACT, $deliveryStage), 403);

        if ($deliveryStage->status !== 'in_progress') {
            abort(403);
        }
    }
}
