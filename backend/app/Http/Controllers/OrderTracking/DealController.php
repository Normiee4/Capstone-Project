<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\User;
use App\Modules\OrderTracking\Services\DealImportService;
use App\Modules\OrderTracking\Services\ProductSuggestionService;
use App\Support\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DealController extends Controller
{
    private const STAGE_ORDER = [
        'lead_crm',
        'accounting',
        'purchasing',
        'inventory',
        'technical',
        'invoice',
        'delivery',
        'collection',
    ];

    public function __construct(
        private readonly DealImportService $dealImportService,
        private readonly ProductSuggestionService $suggestions,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bitrix_deal_id' => ['required', 'string', 'max:50'],
            'deal_number' => ['required', 'string', 'max:100'],
            'bitrix_client_ref' => ['required', 'string', 'max:100'],
            'stage_name' => ['required', 'string'],
            'client_exists' => ['present', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            // A missing or blank name is an ItemLines failure (AC-48), not a request error.
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'max:4294967295'],
            'items.*.unit_price' => ['required', 'numeric', 'max:9999999999999.99', 'decimal:0,2'],
            'stage' => ['prohibited'],
            'stageName' => ['prohibited'],
            'client_reference' => ['prohibited'],
            'clientReference' => ['prohibited'],
            'client_id' => ['prohibited'],
            'selling_price' => ['prohibited'],
            'price' => ['prohibited'],
            'items.*.stage' => ['prohibited'],
            'items.*.stageName' => ['prohibited'],
            'items.*.client_reference' => ['prohibited'],
            'items.*.clientReference' => ['prohibited'],
            'items.*.client_id' => ['prohibited'],
            'items.*.selling_price' => ['prohibited'],
            'items.*.price' => ['prohibited'],
        ]);

        $result = $this->dealImportService->import($validated);

        if ($result instanceof Deal) {
            return response()->json([
                'data' => $this->detailResponse($result),
            ], 201);
        }

        return response()->json([
            'message' => 'The deal failed Lead CRM import checks.',
            'failure' => [
                'import_failure_id' => $result->import_failure_id,
                'bitrix_deal_id' => $result->bitrix_deal_id,
                'deal_number' => $result->deal_number,
                'failed_check' => $result->failed_check,
                'reason' => $result->reason,
                'status' => $result->status,
                'attempts' => $result->attempts,
                'last_attempt_at' => $result->last_attempt_at?->toISOString(),
            ],
        ], 422);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['sometimes', 'string', Rule::in(self::STAGE_ORDER)],
            'status' => ['sometimes', 'string', Rule::in(['active', 'completed', 'cancelled'])],
            'q' => ['sometimes', 'string', 'max:100'],
            // v7.5: the deals open at `stage` that the caller handles, or nobody does.
            'handled_by' => ['sometimes', 'string', Rule::in(['me', 'none']), function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if (! in_array($request->query('stage'), DealStage::CLAIMABLE, true)) {
                    $fail('Choose a stage other than Lead CRM to filter by handler.');
                }
            }],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', 'string', Rule::in([
                'deal_number',
                '-deal_number',
                'imported_at',
                '-imported_at',
            ])],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $query = Deal::query()->with(['stages.handler:id,name']);
        $this->applyVisibility($query, $actor);

        if (isset($validated['stage'])) {
            $query->whereHas('stages', fn (Builder $stages) => $stages
                ->where('stage', $validated['stage']));
        }
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (isset($validated['handled_by'])) {
            $query->whereHas('stages', fn (Builder $stages) => $stages
                ->openWork($validated['stage'])
                ->when(
                    $validated['handled_by'] === 'me',
                    fn (Builder $mine) => $mine->where('handler_user_id', $actor->getKey()),
                    fn (Builder $none) => $none->whereNull('handler_user_id'),
                ));
        }
        if (isset($validated['q'])) {
            $query->where(fn (Builder $search) => $search
                ->where('deal_number', 'like', '%'.$validated['q'].'%')
                ->orWhere('client_name', 'like', '%'.$validated['q'].'%'));
        }

        $sort = $validated['sort'] ?? '-imported_at';
        $descending = str_starts_with($sort, '-');
        $column = ltrim($sort, '-');
        $query->orderBy($column, $descending ? 'desc' : 'asc');

        $perPage = (int) ($validated['per_page'] ?? 15);
        $paginator = $query->paginate($perPage)->appends($request->only([
            'stage',
            'status',
            'q',
            'handled_by',
            'per_page',
            'sort',
        ]));

        $data = collect($paginator->items())->map(fn (Deal $deal): array => [
            'id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'client_name' => $deal->client_name,
            'bitrix_deal_id' => $deal->bitrix_deal_id,
            'status' => $deal->status,
            'imported_at' => $deal->imported_at?->toISOString(),
            'stages' => $this->stageSummary($deal),
        ])->values()->all();

        return response()->json([
            'data' => $data,
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'path' => $paginator->path(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, Deal $deal): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasAction(Action::TRACKING_VIEW, $deal), 403);

        return response()->json([
            'data' => $this->detailResponse($deal),
        ]);
    }

    public function timeline(Request $request, Deal $deal): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasAction(Action::TRACKING_VIEW, $deal), 403);

        $events = $deal->stageEvents()
            ->whereIn('event_type', [
                'deal.imported',
                'check.failed',
                'review.validated',
                'review.approved',
                'review.returned',
                'review.held',
                'review.released',
                'po.drafted',
                'po.terms_updated',
                'po.generated',
                'technical.approved',
                'invoice.issued',
                'rr.started',
                'rr.generated',
                'rr.cost_mismatch',
                'delivery.scheduled',
                'delivery.confirmed',
                'payment.recorded',
                'collection.2307_received',
                'collection.completed',
                'comment.added',
                'cheque.created',
                'stage.moved',
                'stage.mirrored',
                'stage.claimed',
                'stage.released',
                'stage.reassigned',
                'deal.cancelled',
            ])
            ->orderBy('created_at')
            ->orderBy('event_id')
            ->with('actor:id,name')
            ->get();

        $names = User::query()
            ->whereIn('id', $events->flatMap(fn ($event) => [
                $event->payload['from_user_id'] ?? null,
                $event->payload['to_user_id'] ?? null,
            ])->filter()->unique()->values())
            ->pluck('name', 'id');

        $events = $events
            ->map(function ($event) use ($names): array {
                $timelineEvent = [
                    'event_id' => $event->event_id,
                    'type' => $event->event_type,
                    'stage' => $event->stage,
                    'user_id' => $event->actor_user_id,
                    'user_name' => $event->actor?->name,
                    'occurred_at' => $event->created_at?->toISOString(),
                ];

                if (in_array($event->event_type, ['review.returned', 'review.held'], true)) {
                    $timelineEvent['reason'] = $event->payload['reason'] ?? null;
                    $timelineEvent['deal_review_id'] = $event->payload['deal_review_id'] ?? null;
                }

                if ($event->event_type === 'stage.mirrored') {
                    $timelineEvent['bitrix_stage_id'] = $event->payload['bitrix_stage_id'] ?? null;
                }

                if (in_array($event->event_type, ['stage.claimed', 'stage.released', 'stage.reassigned'], true)) {
                    $from = $event->payload['from_user_id'] ?? null;
                    $to = $event->payload['to_user_id'] ?? null;
                    $timelineEvent['from_user_id'] = $from;
                    $timelineEvent['from_user_name'] = $from === null ? null : ($names[$from] ?? null);
                    $timelineEvent['to_user_id'] = $to;
                    $timelineEvent['to_user_name'] = $to === null ? null : ($names[$to] ?? null);
                    $timelineEvent['reason'] = $event->payload['reason'] ?? null;
                }

                return $timelineEvent;
            })
            ->values();

        $deal->loadMissing(['stages.handler:id,name', 'review']);

        return response()->json([
            'data' => [
                'deal_id' => $deal->deal_id,
                'timeline' => $events,
                'stages' => $this->stageDetail($deal),
                'accounting_review' => $deal->review?->summary(),
            ],
        ]);
    }

    public function myStages(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        // What the user may do on each stage (v7.2). The flags use the same
        // rules as the stage actions, so the UI never infers rights from the role.
        $rows = [];
        foreach (self::STAGE_ORDER as $stageKey) {
            $stage = new DealStage(['stage' => $stageKey]);
            $row = [
                'stage' => $stageKey,
                'can_act' => $actor->hasAction(Action::TRACKING_ACT, $stage),
                'can_approve' => $actor->hasAction(Action::TRACKING_STAGE_APPROVE, $stage),
                'can_move' => $actor->hasAction(Action::TRACKING_STAGE_MOVE, $stage),
            ];
            if ($row['can_act'] || $row['can_approve'] || $row['can_move']) {
                $rows[] = $row;
            }
        }

        return response()->json(['data' => $rows]);
    }

    private function applyVisibility(Builder $query, User $actor): void
    {
        Deal::scopeVisibleTo($query, $actor);
    }

    private function detailResponse(Deal $deal): array
    {
        $deal->loadMissing(['items', 'stages.handler:id,name', 'review', 'salesInvoice']);
        $suggestions = $this->suggestions->forItems($deal->items);

        return [
            'id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'bitrix_deal_id' => $deal->bitrix_deal_id,
            'bitrix_client_ref' => $deal->bitrix_client_ref,
            'client' => [
                'name' => $deal->client_name,
                'contact' => $deal->client_contact,
                'phone' => $deal->client_phone,
                'email' => $deal->client_email,
                'address' => $deal->client_address,
            ],
            'sales_agent' => $deal->sales_agent,
            'status' => $deal->status,
            'overall_status' => in_array($deal->status, ['completed', 'cancelled'], true)
                ? $deal->status
                : 'active',
            'imported_at' => $deal->imported_at?->toISOString(),
            'sales_owner_user_id' => $deal->sales_owner_user_id,
            'items' => $deal->items->map(fn ($item): array => [
                'deal_item_id' => $item->deal_item_id,
                'product_name' => $item->product_name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'suggested_product' => $suggestions[$item->deal_item_id] ?? null,
            ])->values()->all(),
            'stages' => $this->stageDetail($deal),
            'accounting_review' => $deal->review?->summary(),
            'sales_invoice' => $this->salesInvoiceSummary($deal),
        ];
    }

    private function stageSummary(Deal $deal): array
    {
        $stages = $deal->stages->keyBy('stage');

        return collect(self::STAGE_ORDER)
            ->filter(fn (string $stage) => $stages->has($stage))
            ->map(fn (string $stage): array => [
                'stage' => $stage,
                'status' => $stages->get($stage)->status,
                'handler' => $this->handler($stages->get($stage)),
            ])
            ->values()
            ->all();
    }

    private function stageDetail(Deal $deal): array
    {
        $stages = $deal->stages->keyBy('stage');

        return collect(self::STAGE_ORDER)
            ->filter(fn (string $stage) => $stages->has($stage))
            ->map(fn (string $stage): array => [
                'stage' => $stage,
                'status' => $stages->get($stage)->status,
                'started_at' => $stages->get($stage)->started_at?->toISOString(),
                'completed_at' => $stages->get($stage)->completed_at?->toISOString(),
                'handler' => $this->handler($stages->get($stage)),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function handler(DealStage $stage): ?array
    {
        $handler = $stage->handler;

        return $handler === null ? null : ['id' => $handler->id, 'name' => $handler->name];
    }

    private function salesInvoiceSummary(Deal $deal): ?array
    {
        $invoice = $deal->salesInvoice;
        if ($invoice === null) {
            return null;
        }

        // Gross profit is left out: Sales employees can open their own deals.
        return [
            'invoice_id' => $invoice->invoice_id,
            'invoice_number' => $invoice->invoice_number,
            'si_date' => $invoice->si_date->format('Y-m-d'),
            'status' => $invoice->status,
            'payment_mode_id' => $invoice->payment_mode_id,
            'payment_term_id' => $invoice->payment_term_id,
            'vat_type_id' => $invoice->vat_type_id,
            'sale_category' => $invoice->sale_category,
            'is_government' => $invoice->is_government,
            'gross' => (string) $invoice->gross,
            'vat_amount' => (string) $invoice->vat_amount,
            'net' => (string) $invoice->net,
            'withholding_amount' => (string) $invoice->withholding_amount,
            'total' => (string) $invoice->total,
            'document_type' => $invoice->document_type,
            'dr_number' => $invoice->deliveryReceipt?->dr_number,
        ];
    }
}
