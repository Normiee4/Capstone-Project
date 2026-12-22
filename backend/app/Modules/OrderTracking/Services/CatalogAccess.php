<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\User;
use App\Support\Action;

/**
 * Products, suppliers and restock POs belong to no deal, so there is no deal
 * or stage record to check. Unsaved ones stand in for "any deal" and "the
 * Purchasing stage", which keeps the rules in one place: the models.
 */
class CatalogAccess
{
    public static function canRead(User $user): bool
    {
        return $user->hasAction(Action::TRACKING_VIEW, new Deal);
    }

    public static function canWrite(User $user): bool
    {
        return $user->hasAction(Action::TRACKING_ACT, new DealStage(['stage' => 'purchasing']));
    }

    /**
     * Receiving a restock PO.
     */
    public static function canReceive(User $user): bool
    {
        return $user->hasAction(Action::TRACKING_ACT, new DealStage(['stage' => 'inventory']));
    }

    /**
     * Only department heads hold tracking.approve_process, so with canWrite this
     * is the Purchasing head (v7.2).
     */
    public static function canRestock(User $user): bool
    {
        return self::canWrite($user) && $user->hasAction(Action::TRACKING_APPROVE_PROCESS, new Deal);
    }
}
