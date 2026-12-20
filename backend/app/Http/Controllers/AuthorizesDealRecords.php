<?php

namespace App\Http\Controllers;

use App\Models\Module;
use App\Models\User;
use App\Support\Action;

trait AuthorizesDealRecords
{
    /** These records become Order Tracking deals, so writing them needs the same permission as a deal import. */
    private function authorizeDealRecords(User $actor, Module $module): void
    {
        abort_if(
            $module->creates_deals && ! $actor->hasAction(Action::TRACKING_IMPORT_RETRY),
            403,
            'You are not authorized to import deals.',
        );
    }
}
