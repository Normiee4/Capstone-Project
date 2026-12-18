<?php

namespace App\Http\Controllers;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\StageEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only business activity monitoring across order-tracking stages. */
class ActivityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $visible = fn () => Deal::scopeVisibleTo(Deal::query(), $request->user())->select('deal_id');

        $stages = DealStage::query()
            ->whereIn('deal_id', $visible()->where('status', 'active'))
            ->groupBy('stage', 'status')
            ->selectRaw('stage, status, count(*) as total')
            ->get()
            ->groupBy('stage')
            ->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn ($total) => (int) $total));

        $events = StageEvent::query()
            ->whereIn('deal_id', $visible())
            ->with(['deal:deal_id,deal_number', 'actor:id,name'])
            ->orderByDesc('event_id')
            ->paginate(25);

        return response()->json([
            'stages' => (object) $stages->all(),
            'data' => $events->map(fn (StageEvent $event): array => [
                'event_id' => $event->event_id,
                'deal_number' => $event->deal?->deal_number,
                'stage' => $event->stage,
                'type' => $event->event_type,
                'actor' => $event->actor?->name,
                'occurred_at' => $event->created_at?->toISOString(),
            ]),
            'meta' => [
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'total' => $events->total(),
            ],
        ]);
    }
}
