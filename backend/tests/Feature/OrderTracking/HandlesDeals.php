<?php

namespace Tests\Feature\OrderTracking;

use App\Models\OrderTracking\DealStage;
use App\Models\User;

/**
 * Since v7.5 an assigned employee works on a deal's stage only while handling
 * it (deal-handlers.md). Suites written before that make their acting employee
 * the handler of every deal at the stage: existing ones, and ones created
 * later until another employee of the stage takes over. DealHandlerTest covers
 * the claim itself.
 */
trait HandlesDeals
{
    /** @var array<string, int> */
    private array $stageHandlers = [];

    private function handleStage(User $user, string $stage): User
    {
        DealStage::query()->where('stage', $stage)->whereNull('handler_user_id')
            ->update(['handler_user_id' => $user->id]);

        if ($this->stageHandlers === []) {
            DealStage::creating(function (DealStage $row): void {
                $row->handler_user_id ??= $this->stageHandlers[$row->stage] ?? null;
            });
        }
        $this->stageHandlers[$stage] = $user->id;

        return $user;
    }
}
