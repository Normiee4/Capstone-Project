<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Jobs\MirrorBitrix24Deal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives Bitrix24 outbound webhook events and queues the stage mirror. */
class Bitrix24EventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('services.bitrix24.app_token');
        $given = $request->input('auth.application_token');
        abort_unless($expected !== '' && is_string($given) && hash_equals($expected, $given), 401);

        if ($request->input('event') !== 'ONCRMDEALUPDATE') {
            return response()->json(['queued' => false]);
        }

        $id = $request->validate([
            'data.FIELDS.ID' => ['required', 'string', 'regex:/^[1-9]\d{0,19}$/'],
        ])['data']['FIELDS']['ID'];

        MirrorBitrix24Deal::dispatch($id);

        return response()->json(['queued' => true]);
    }
}
