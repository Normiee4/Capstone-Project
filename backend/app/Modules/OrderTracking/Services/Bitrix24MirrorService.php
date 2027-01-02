<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\StageEvent;
use App\Modules\ModuleRegistry\Services\Bitrix24Client;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Slice H: mirrors a Bitrix24 Operation Process stage onto the deal, forward
 * only, with no checks and no document changes.
 */
class Bitrix24MirrorService
{
    /** Bitrix24 Operation Process stage ID => Order Tracking stage ('done' = deal won). */
    public const STAGES = [
        'C1:UC_AZF3VY' => 'accounting',
        'C1:NEW' => 'purchasing',
        'C1:UC_40MQEY' => 'inventory',
        'C1:UC_Z3JZH7' => 'technical',
        'C1:UC_F9TDRJ' => 'invoice',
        'C1:UC_K19VIP' => 'delivery',
        'C1:UC_5WR1O5' => 'collection',
        'C1:WON' => 'done',
    ];

    private const ORDER = ['accounting', 'purchasing', 'inventory', 'technical', 'invoice', 'delivery', 'collection', 'done'];

    public function mirror(string $bitrixDealId): void
    {
        $deal = Deal::query()->where('bitrix_deal_id', $bitrixDealId)->first();
        if ($deal === null) {
            Log::info('Bitrix24 mirror: no Order Tracking deal.', ['bitrix_deal_id' => $bitrixDealId]);

            return;
        }
        if ($deal->status !== 'active') {
            return;
        }

        $fields = $this->fetch($bitrixDealId);
        $category = TextSanitizer::sanitize((string) ($fields['CATEGORY_ID'] ?? ''));
        $stageId = mb_strtoupper(TextSanitizer::sanitize((string) ($fields['STAGE_ID'] ?? '')));

        if ($category !== '1') {
            Log::info('Bitrix24 mirror: not the Operation Process pipeline.', ['bitrix_deal_id' => $bitrixDealId]);

            return;
        }

        if (self::titleCancels(TextSanitizer::sanitize((string) ($fields['TITLE'] ?? '')))) {
            $this->cancel($deal, $stageId);

            return;
        }

        $target = self::STAGES[$stageId] ?? null;
        if ($target === null) {
            Log::info('Bitrix24 mirror: stage ignored.', ['bitrix_deal_id' => $bitrixDealId, 'stage_id' => $stageId]);

            return;
        }

        $this->move($deal, $target, $stageId);
    }

    /** @return array<string, mixed> */
    private function fetch(string $bitrixDealId): array
    {
        $record = RegistryDealSource::records()->where('external_id', $bitrixDealId)->orderBy('record_id')->first();
        $module = $record?->module;
        $endpoint = $module?->connection_config['endpoint'] ?? null;
        if ($module?->connection_status !== 'connected' || ! Bitrix24Client::isWebhook($endpoint)) {
            throw new RuntimeException('Bitrix24 is not connected.');
        }

        $result = (new Bitrix24Client($endpoint))->request('crm.deal.get', ['id' => $bitrixDealId])['result'];

        return is_array($result) ? $result : [];
    }

    private function cancel(Deal $deal, string $stageId): void
    {
        DB::transaction(function () use ($deal, $stageId): void {
            $locked = Deal::query()->whereKey($deal->deal_id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                return;
            }

            $stages = $locked->stages()->get()->keyBy('stage');
            $current = collect(self::ORDER)->first(
                fn (string $key) => $key === 'done' || ! in_array($stages->get($key)?->status, ['done', 'not_required'], true)
            );
            $stage = $current === 'done' ? 'collection' : $current;

            $locked->forceFill(['status' => 'cancelled'])->save();
            // A generated PO has nothing received yet; partly or fully received POs stay (OT-LC-12).
            PurchaseOrder::query()->where('deal_id', $locked->deal_id)->where('status', 'generated')->update(['status' => 'cancelled']);

            $payload = ['source' => 'bitrix24', 'bitrix_stage_id' => $stageId];
            StageEvent::create([
                'deal_id' => $locked->deal_id,
                'stage' => $stage,
                'event_type' => 'deal.cancelled',
                'actor_user_id' => null,
                'payload' => $payload,
            ]);

            DB::afterCommit(fn () => event(new TrackingActionCompleted($locked, $stage, null, 'deal.cancelled', $payload)));
        });
    }

    private function move(Deal $deal, string $target, string $stageId): void
    {
        DB::transaction(function () use ($deal, $target, $stageId): void {
            $locked = Deal::query()->whereKey($deal->deal_id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                return;
            }

            /** @var Collection<string, DealStage> $stages */
            $stages = $locked->stages()->orderBy('deal_stage_id')->lockForUpdate()->get()->keyBy('stage');
            $current = collect(self::ORDER)->first(
                fn (string $key) => $key === 'done' || ! in_array($stages->get($key)?->status, ['done', 'not_required'], true)
            );

            $targetIndex = array_search($target, self::ORDER, true);
            if (array_search($current, self::ORDER, true) >= $targetIndex) {
                if ($current !== $target) {
                    Log::info('Bitrix24 mirror: backwards move ignored.', ['deal_id' => $locked->deal_id, 'stage_id' => $stageId]);
                }

                return;
            }

            $at = now();
            $skipped = [];
            $completed = [];
            // Done finishes Collection too; otherwise every stage before the target is passed over.
            $passed = $target === 'done' ? array_slice(self::ORDER, 0, 7) : array_slice(self::ORDER, 0, $targetIndex);
            foreach ($passed as $key) {
                $stage = $stages->get($key);
                if ($stage === null || in_array($stage->status, ['done', 'not_required'], true)) {
                    continue;
                }

                $skipped[] = $key;
                if ($key === 'technical' && $stage->status === 'not_started') {
                    $stage->forceFill(['status' => 'not_required', 'started_at' => null, 'completed_at' => null])->save();

                    continue;
                }

                $stage->forceFill(['status' => 'done', 'started_at' => $stage->started_at ?? $at, 'completed_at' => $at])->save();
                $completed[] = $stage;
            }

            if ($target === 'done') {
                $locked->forceFill(['status' => 'completed'])->save();
                $eventStage = $stages['collection'];
            } else {
                $eventStage = $stages[$target];
                $eventStage->forceFill(['status' => 'in_progress', 'started_at' => $eventStage->started_at ?? $at, 'completed_at' => null])->save();
            }

            $payload = [
                'bitrix_stage_id' => $stageId,
                'from_stage' => $current,
                'to_stage' => $target,
                'skipped_stages' => $skipped,
            ];
            StageEvent::create([
                'deal_id' => $locked->deal_id,
                'stage' => $eventStage->stage,
                'event_type' => 'stage.mirrored',
                'actor_user_id' => null,
                'payload' => $payload,
            ]);

            $eventPayload = $payload + ['source' => 'bitrix24'];
            DB::afterCommit(function () use ($locked, $eventStage, $completed, $eventPayload): void {
                event(new TrackingActionCompleted($locked, $eventStage->stage, null, 'stage.mirrored', $eventPayload));
                foreach ($completed as $stage) {
                    event(new DealStageCompleted($locked, $stage, null, 'stage.mirrored', $eventPayload));
                }
            });
        });
    }

    /** OT-BM-05: "cancel" as a whole word, so "Cancelo Trading" is not a cancellation (AC-361). */
    private static function titleCancels(string $title): bool
    {
        return preg_match('/(?<!\p{L})cancel(?:s|ed|led|lation)?(?!\p{L})/iu', $title) === 1;
    }
}
