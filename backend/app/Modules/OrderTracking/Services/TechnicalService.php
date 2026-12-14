<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TechnicalService
{
    public function route(Deal $deal, User $actor, bool $technicalRequired): array
    {
        return DB::transaction(function () use ($deal, $actor, $technicalRequired): array {
            $inventoryStage = $deal->stages()
                ->where('stage', 'inventory')
                ->lockForUpdate()
                ->firstOrFail();
            $technicalStage = $deal->stages()
                ->where('stage', 'technical')
                ->lockForUpdate()
                ->firstOrFail();
            $invoiceStage = $deal->stages()
                ->where('stage', 'invoice')
                ->lockForUpdate()
                ->firstOrFail();

            if ($inventoryStage->status !== 'done') {
                abort(422);
            }

            if (
                $technicalStage->status !== 'not_started'
                || $invoiceStage->status !== 'not_started'
            ) {
                abort(409);
            }

            $routedAt = now();

            if ($technicalRequired) {
                $technicalStage->status = 'in_progress';
                $technicalStage->started_at = $routedAt;
                $technicalStage->completed_at = null;
                $technicalStage->save();
            } else {
                $technicalStage->status = 'not_required';
                $technicalStage->started_at = null;
                $technicalStage->completed_at = null;
                $technicalStage->save();

                $invoiceStage->status = 'in_progress';
                $invoiceStage->started_at = $routedAt;
                $invoiceStage->completed_at = null;
                $invoiceStage->save();
            }

            $eventPayload = [
                'technical_required' => $technicalRequired,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'inventory',
                'event_type' => 'technical.routed',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $inventoryStage, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'inventory',
                    $actor,
                    'technical.routed',
                    $eventPayload,
                ));
            });

            return [
                'deal_id' => $deal->deal_id,
                'technical_required' => $technicalRequired,
                'stages' => [
                    'inventory' => $inventoryStage->status,
                    'technical' => $technicalStage->status,
                    'invoice' => $invoiceStage->status,
                ],
            ];
        });
    }

    public function approve(Deal $deal, User $actor): array
    {
        return DB::transaction(function () use ($deal, $actor): array {
            $technicalStage = $deal->stages()
                ->where('stage', 'technical')
                ->lockForUpdate()
                ->firstOrFail();
            $invoiceStage = $deal->stages()
                ->where('stage', 'invoice')
                ->lockForUpdate()
                ->firstOrFail();

            if ($technicalStage->status === 'done') {
                abort(409);
            }

            if ($technicalStage->status !== 'in_progress') {
                abort(403);
            }

            $approvedAt = now();
            $approvedAtIso = $approvedAt->toISOString();

            $technicalStage->status = 'done';
            $technicalStage->completed_at = $approvedAt;
            $technicalStage->save();

            $invoiceStage->status = 'in_progress';
            $invoiceStage->started_at ??= $approvedAt;
            $invoiceStage->completed_at = null;
            $invoiceStage->save();

            $eventPayload = [
                'approved_by' => $actor->getKey(),
                'approved_at' => $approvedAtIso,
            ];

            StageEvent::create([
                'deal_id' => $deal->deal_id,
                'stage' => 'technical',
                'event_type' => 'technical.approved',
                'actor_user_id' => $actor->getKey(),
                'payload' => $eventPayload,
            ]);

            DB::afterCommit(function () use ($deal, $technicalStage, $actor, $eventPayload): void {
                event(new TrackingActionCompleted(
                    $deal,
                    'technical',
                    $actor,
                    'technical.approved',
                    $eventPayload,
                ));
                event(new DealStageCompleted(
                    $deal,
                    $technicalStage,
                    $actor,
                    'technical.approved',
                    $eventPayload,
                ));
            });

            return [
                'deal_id' => $deal->deal_id,
                'approved_by' => $actor->getKey(),
                'approved_at' => $approvedAtIso,
                'stages' => [
                    'technical' => $technicalStage->status,
                    'invoice' => $invoiceStage->status,
                ],
            ];
        });
    }

    public function show(Deal $deal): array
    {
        $technicalStage = $deal->stages()
            ->where('stage', 'technical')
            ->firstOrFail();

        $durationSeconds = null;
        if ($technicalStage->started_at !== null && $technicalStage->completed_at !== null) {
            $durationSeconds = (int) (
                $technicalStage->completed_at->getTimestamp()
                - $technicalStage->started_at->getTimestamp()
            );
        }

        $items = $deal->items()
            ->get(['deal_item_id', 'product_name', 'quantity'])
            ->map(fn ($item): array => [
                'deal_item_id' => $item->deal_item_id,
                'product_name' => $item->product_name,
                'quantity' => (int) $item->quantity,
            ])
            ->values()
            ->all();

        return [
            'deal_id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'status' => $technicalStage->status,
            'started_at' => $technicalStage->started_at?->toISOString(),
            'completed_at' => $technicalStage->completed_at?->toISOString(),
            'duration_seconds' => $durationSeconds,
            'items' => $items,
        ];
    }
}
