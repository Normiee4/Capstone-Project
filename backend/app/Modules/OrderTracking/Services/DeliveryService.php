<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\Delivery;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\CodAmount;
use App\Modules\OrderTracking\Chain\NotScheduled;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DeliveryService
{
    public function __construct(private readonly StockService $stockService) {}

    public function schedule(Deal $deal, User $actor, array $data): array
    {
        return DB::transaction(function () use ($deal, $actor, $data): array {
            $deliveryStage = $deal->stages()
                ->where('stage', 'delivery')
                ->lockForUpdate()
                ->firstOrFail();

            if ($deliveryStage->status !== 'in_progress') {
                abort(403);
            }

            $hasDelivery = Delivery::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->exists();

            $failure = (new ChainRunner([
                new NotScheduled,
            ]))->run([
                'has_delivery' => $hasDelivery,
            ]);

            if ($failure !== null) {
                return $this->recordFailure($deal, $actor, $failure->toArray());
            }

            $invoice = SalesInvoice::query()
                ->where('deal_id', $deal->deal_id)
                ->lockForUpdate()
                ->first();

            $delivery = Delivery::create([
                'deal_id' => $deal->deal_id,
                'invoice_id' => $invoice?->invoice_id,
                'schedule_date' => $data['schedule_date'],
                'slot' => $data['slot'],
                'address' => $data['address'],
                'personnel' => $data['personnel'],
                'cod_collected_amount' => null,
                'delivered_at' => null,
                'status' => 'scheduled',
                'box_count' => $data['box_count'] ?? 1,
                'vehicle_type' => $data['vehicle_type'] ?? null,
                'remarks' => $data['remarks'] ?? null,
            ]);

            $eventPayload = [
                'delivery_id' => $delivery->delivery_id,
                'schedule_date' => $data['schedule_date'],
                'slot' => $data['slot'],
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'delivery',
                'event_type' => 'delivery.scheduled',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'delivery',
                    $actor,
                    'delivery.scheduled',
                    $eventPayload,
                ));
            });

            return [
                'delivery_id' => $delivery->delivery_id,
                'deal_id' => $delivery->deal_id,
                'invoice_id' => $delivery->invoice_id,
                'schedule_date' => $data['schedule_date'],
                'slot' => $delivery->slot,
                'address' => $delivery->address,
                'personnel' => $delivery->personnel,
                'cod_collected_amount' => null,
                'delivered_at' => null,
                'status' => $delivery->status,
                'box_count' => $delivery->box_count,
                'vehicle_type' => $delivery->vehicle_type,
                'remarks' => $delivery->remarks,
                'has_proof_photo' => false,
            ];
        });
    }

    public function confirm(Delivery $delivery, User $actor, array $data, UploadedFile $photo): array
    {
        $photoPath = null;

        try {
            return DB::transaction(function () use ($delivery, $actor, $data, $photo, &$photoPath): array {
                $delivery = Delivery::query()
                    ->where('delivery_id', $delivery->delivery_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $deal = $delivery->deal()->firstOrFail();

                $deliveryStage = $deal->stages()
                    ->where('stage', 'delivery')
                    ->lockForUpdate()
                    ->firstOrFail();
                $collectionStage = $deal->stages()
                    ->where('stage', 'collection')
                    ->firstOrFail();

                if ($deliveryStage->status !== 'in_progress' || $delivery->status !== 'scheduled') {
                    abort(403);
                }

                $paymentMode = SalesInvoice::query()
                    ->where('deal_id', $deal->deal_id)
                    ->lockForUpdate()
                    ->first()
                    ?->paymentMode;
                $isCod = $paymentMode !== null
                    && strcasecmp(trim((string) $paymentMode->name), 'COD') === 0;

                $failure = (new ChainRunner([
                    new CodAmount,
                ]))->run([
                    'is_cod' => $isCod,
                    'cod_collected_amount' => $data['cod_collected_amount'] ?? null,
                ]);

                if ($failure !== null) {
                    return $this->recordFailure($deal, $actor, $failure->toArray());
                }

                $codAmount = null;
                if ($isCod) {
                    $codAmount = number_format((float) $data['cod_collected_amount'], 2, '.', '');
                }

                $deliveredAt = now()->format('Y-m-d H:i:s');
                $delivery->status = 'delivered';
                $delivery->delivered_at = $deliveredAt;
                $delivery->cod_collected_amount = $codAmount;
                $photoPath = $photo->store('delivery-proofs', 'local');
                $delivery->proof_photo_path = $photoPath;
                $delivery->save();

                $this->stockService->removeForDeal($deal);

                // v6.0: Collection starts when the deal is moved (StageMoveService).
                $deliveryStage->status = 'ready';
                $deliveryStage->save();

                $eventPayload = [
                    'delivery_id' => $delivery->delivery_id,
                    'delivered_at' => $deliveredAt,
                    'cod_collected_amount' => $codAmount,
                ];

                StageEvent::create([
                    'deal_id' => $deal->deal_id,
                    'stage' => 'delivery',
                    'event_type' => 'delivery.confirmed',
                    'actor_user_id' => $actor->getKey(),
                    'payload' => $eventPayload,
                ]);

                DB::afterCommit(function () use ($deal, $actor, $eventPayload): void {
                    event(new TrackingActionCompleted(
                        $deal,
                        'delivery',
                        $actor,
                        'delivery.confirmed',
                        $eventPayload,
                    ));
                });

                return [
                    'delivery_id' => $delivery->delivery_id,
                    'deal_id' => $delivery->deal_id,
                    'invoice_id' => $delivery->invoice_id,
                    'schedule_date' => $delivery->schedule_date->format('Y-m-d'),
                    'slot' => $delivery->slot,
                    'address' => $delivery->address,
                    'personnel' => $delivery->personnel,
                    'cod_collected_amount' => $codAmount,
                    'delivered_at' => $deliveredAt,
                    'status' => $delivery->status,
                    'box_count' => $delivery->box_count,
                    'vehicle_type' => $delivery->vehicle_type,
                    'remarks' => $delivery->remarks,
                    'has_proof_photo' => true,
                    'stages' => [
                        'delivery' => $deliveryStage->status,
                        'collection' => $collectionStage->status,
                    ],
                ];
            });
        } catch (Throwable $e) {
            if ($photoPath !== null) {
                Storage::disk('local')->delete($photoPath);
            }

            throw $e;
        }
    }

    private function recordFailure(Deal $deal, User $actor, array $failure): array
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'delivery',
            'event_type' => 'check.failed',
            'actor_user_id' => $actor->getKey(),
            'payload' => $failure,
        ]);

        DB::afterCommit(function () use ($deal, $actor, $failure): void {
            event(new TrackingActionCompleted(
                $deal,
                'delivery',
                $actor,
                'check.failed',
                $failure,
            ));
        });

        return ['failure' => $failure];
    }
}
