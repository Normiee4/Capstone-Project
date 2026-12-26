<?php

namespace App\Modules\OrderTracking\Services;

use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\Payment;
use App\Models\OrderTracking\StageAssignment;
use App\Models\OrderTracking\StageComment;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The stage dashboard on the workspace Overview (dashboards.md, v7.4).
 * Reads only: it writes no history and no audit row.
 */
class StageDashboardService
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

    private const NOT_WORK = ['comment.added', 'check.failed', 'stage.mirrored', 'stage.claimed', 'stage.released', 'stage.reassigned'];
    private const OPEN_STATUSES = ['in_progress', 'partial', 'returned'];

    private const NOT_WORK = ['comment.added', 'check.failed', 'stage.mirrored'];

    private const NEEDS_ACTION_LIMIT = 5;

    private CarbonImmutable $now;

    public function __construct(
        private readonly CollectionService $collection,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $actor): array
    {
        $this->now = CarbonImmutable::now();
        $role = $actor->role?->role_name;
        $stage = $actor->departmentStage();

        if (! in_array($role, ['dept_head', 'employee'], true) || $stage === null) {
            return $this->response($role, null, null, 30, [], []);
        }

        if ($stage === 'lead_crm') {
            return $role === 'dept_head'
                ? $this->response($role, $stage, null, 30, $this->salesHeadKpis(), $this->activeDeals(null))
                : $this->response($role, $stage, null, 30, $this->salesEmployeeKpis($actor), $this->activeDeals($actor));
        }

        if ($role === 'dept_head') {
            $kpis = $stage === 'collection' ? $this->collectionHeadKpis($actor) : $this->stageHeadKpis($stage);

            return $this->response($role, $stage, null, 30, $kpis, $this->waitingDeals($stage, includeSignOff: true), $this->workload($actor, $stage));
            return $this->response($role, $stage, null, 30, $kpis, $this->waitingDeals($stage, includeSignOff: true));
        }

        $assigned = StageAssignment::query()
            ->where('user_id', $actor->getKey())
            ->where('stage', $stage)
            ->exists();

        if (! $assigned) {
            return $this->response($role, $stage, false, 7, [], []);
        }

        return $this->response($role, $stage, true, 7, $this->stageEmployeeKpis($actor, $stage), $this->waitingDeals($stage, includeSignOff: false, forUser: $actor));
        return $this->response($role, $stage, true, 7, $this->stageEmployeeKpis($actor, $stage), $this->waitingDeals($stage, includeSignOff: false));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stageHeadKpis(string $stage): array
    {
        $open = $this->openRows($stage);
        $signOff = $this->signOffRows($stage);
        $current = $this->movedRows($stage, $this->periodStart(30), $this->now);
        $previous = $this->movedRows($stage, $this->periodStart(60), $this->periodStart(30));
        $cycleTime = $this->meanHours($current);

        return [
            $this->waitingKpi('open', 'Deals at your stage', $open, $this->targetDays()),
            $this->waitingKpi('sign_off', 'Waiting for your sign-off', $signOff, $this->signOffDays()),
            $this->kpi(
                'cycle_time',
                'Average time at your stage',
                'hours',
                $cycleTime,
                $this->meanHours($previous),
                null,
                $cycleTime !== null && $cycleTime > $this->targetDays() * 24,
            ),
            $this->kpi('moved', 'Moved on', 'count', $current->count(), $previous->count(), null, false),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectionHeadKpis(User $actor): array
    {
        $rows = collect($this->collection->unpaidReport($actor, $this->now->format('Y-m-d')));
        $overdue = $rows->filter(fn (array $row): bool => $row['due_date'] < $this->now->format('Y-m-d'));
        $overdueSum = $this->sumMoney($overdue, 'unpaid');

        return [
            $this->kpi('unpaid', 'Unpaid balance', 'money', $this->sumMoney($rows, 'unpaid'), null, $this->plural($rows->count(), 'Across %d invoice', 'Across %d invoices'), false),
            $this->kpi('overdue', 'Overdue balance', 'money', $overdueSum, null, $this->plural($overdue->count(), '%d invoice past due', '%d invoices past due'), $overdue->isNotEmpty() && $overdueSum !== '0.00'),
            $this->kpi(
                'collected',
                'Collected',
                'money',
                $this->collected($this->periodStart(30), $this->now),
                $this->collected($this->periodStart(60), $this->periodStart(30)),
                null,
                false,
            ),
            $this->waitingKpi('sign_off', 'Ready to close', $this->signOffRows('collection'), $this->signOffDays()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function salesHeadKpis(): array
    {
        $current = [$this->periodStart(30), $this->now];
        $previous = [$this->periodStart(60), $this->periodStart(30)];
        $won = fn (array $range): int => Deal::query()->where('imported_at', '>=', $range[0])->where('imported_at', '<', $range[1])->count();
        $cancelled = fn (array $range): int => StageEvent::query()
            ->where('event_type', 'deal.cancelled')
            ->where('created_at', '>=', $range[0])
            ->where('created_at', '<', $range[1])
            ->distinct('deal_id')
            ->count('deal_id');

        return [
            $this->kpi('active', 'Deals in progress', 'count', Deal::query()->where('status', 'active')->count(), null, null, false),
            $this->kpi('won', 'Deals won', 'count', $won($current), $won($previous), null, false),
            $this->kpi('completed', 'Deals completed', 'count', $this->completedCount(null, $current), $this->completedCount(null, $previous), null, false),
            $this->kpi('cancelled', 'Deals cancelled', 'count', $cancelled($current), $cancelled($previous), null, false),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function salesEmployeeKpis(User $actor): array
    {
        $mine = Deal::query()->where('sales_owner_user_id', $actor->getKey());
        $myDealIds = (clone $mine)->pluck('deal_id')->all();
        $rows = collect($this->collection->unpaidReport($actor, $this->now->format('Y-m-d')))
            ->filter(fn (array $row): bool => in_array($row['deal_id'], $myDealIds, true));
        $overdue = $rows->filter(fn (array $row): bool => $row['due_date'] < $this->now->format('Y-m-d'));

        return [
            $this->kpi('active', 'Your deals in progress', 'count', (clone $mine)->where('status', 'active')->count(), null, null, false),
            $this->kpi(
                'completed',
                'Your deals completed',
                'count',
                $this->completedCount($actor, [$this->periodStart(30), $this->now]),
                $this->completedCount($actor, [$this->periodStart(60), $this->periodStart(30)]),
                null,
                false,
            ),
            $this->kpi(
                'unpaid',
                'Unpaid on your deals',
                'money',
                $this->sumMoney($rows, 'unpaid'),
                null,
                $overdue->isEmpty() ? null : $this->plural($overdue->count(), '%d invoice past due', '%d invoices past due'),
                $overdue->isNotEmpty(),
            ),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stageEmployeeKpis(User $actor, string $stage): array
    {
        $work = fn (CarbonImmutable $from, CarbonImmutable $to): int => StageEvent::query()
            ->where('actor_user_id', $actor->getKey())
            ->where('stage', $stage)
            ->whereNotNull('deal_id')
            ->whereNotIn('event_type', self::NOT_WORK)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->distinct('deal_id')
            ->count('deal_id');

        $mentions = StageComment::query()
            ->whereJsonContains('mentioned_user_ids', $actor->getKey())
            ->whereHas('deal', fn (Builder $query) => $query->visibleTo($actor))
            ->where('created_at', '>=', $this->periodStart(7))
            ->count();

        $open = $this->openRows($stage);
        $mine = $open->filter(fn (array $item): bool => (int) $item['row']->handler_user_id === (int) $actor->getKey());
        $unclaimed = $open->filter(fn (array $item): bool => $item['row']->handler_user_id === null);

        return [
            $this->waitingKpi('mine', 'Your deals', $mine, $this->targetDays()),
            $this->waitingKpi('unclaimed', 'Waiting for someone to claim', $unclaimed, $this->targetDays()),
        return [
            $this->waitingKpi('queue', 'Deals to work on', $this->openRows($stage), $this->targetDays()),
            $this->kpi('done', 'Your work this week', 'count', $work($this->periodStart(7), $this->now), $work($this->periodStart(14), $this->periodStart(7)), null, false),
            $this->kpi('mentions', 'Mentions of you', 'count', $mentions, null, null, false),
        ];
    }

    /**
     * Open rows of a stage, each with its waiting-since time.
     *
     * @return Collection<int, array{row: DealStage, since: CarbonImmutable}>
     */
    private function openRows(string $stage): Collection
    {
        // A validated Accounting deal waits for the head, not the employees.
        return DealStage::query()
            ->with(['deal', 'handler:id,name'])
            ->openWork($stage)
        return $this->activeStageRows($stage)
            ->whereIn('status', self::OPEN_STATUSES)
            // A validated Accounting deal waits for the head, not the employees.
            ->when($stage === 'accounting', fn (Builder $query) => $query
                ->whereDoesntHave('deal.review', fn (Builder $review) => $this->awaitingApproval($review)))
            ->get()
            ->map(fn (DealStage $row): array => [
                'row' => $row,
                'since' => CarbonImmutable::make($row->started_at) ?? CarbonImmutable::make($row->deal->imported_at) ?? $this->now,
            ]);
    }

    /**
     * Rows waiting for the head: `ready`, and for Accounting a validated review
     * that is not approved and not on hold, because only the head approves.
     *
     * @return Collection<int, array{row: DealStage, since: CarbonImmutable}>
     */
    private function signOffRows(string $stage): Collection
    {
        $rows = $this->activeStageRows($stage)
            ->where(function (Builder $query) use ($stage): void {
                $query->where('status', 'ready');
                if ($stage === 'accounting') {
                    $query->orWhere(fn (Builder $pending) => $pending
                        ->where('status', 'in_progress')
                        ->whereHas('deal.review', fn (Builder $review) => $this->awaitingApproval($review)));
                }
            })
            ->get();

        $latest = StageEvent::query()
            ->whereIn('deal_id', $rows->pluck('deal_id'))
            ->where('stage', $stage)
            ->whereNotIn('event_type', ['comment.added', 'check.failed'])
            ->selectRaw('deal_id, MAX(created_at) as latest_at')
            ->groupBy('deal_id')
            ->pluck('latest_at', 'deal_id');

        return $rows->map(fn (DealStage $row): array => [
            'row' => $row,
            'since' => isset($latest[$row->deal_id])
                ? CarbonImmutable::parse($latest[$row->deal_id], 'UTC')
                : (CarbonImmutable::make($row->started_at) ?? $this->now),
        ]);
    }

    private function awaitingApproval(Builder $review): Builder
    {
        return $review
            ->whereNotNull('validated_at')
            ->whereNull('approved_at')
            ->whereNull('held_at');
    }

    private function activeStageRows(string $stage): Builder
    {
        return DealStage::query()
            ->with(['deal', 'handler:id,name'])
            ->with('deal')
            ->where('stage', $stage)
            ->whereHas('deal', fn (Builder $deal) => $deal->where('status', 'active'));
    }

    /**
     * @return Collection<int, DealStage>
     */
    private function movedRows(string $stage, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DealStage::query()
            ->where('stage', $stage)
            ->where('status', 'done')
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to)
            ->whereHas('deal', fn (Builder $deal) => $deal->where('status', '!=', 'cancelled'))
            ->get(['deal_stage_id', 'deal_id', 'started_at', 'completed_at']);
    }

    /**
     * @param  Collection<int, DealStage>  $rows
     */
    private function meanHours(Collection $rows): ?float
    {
        $hours = $rows
            ->filter(fn (DealStage $row): bool => $row->started_at !== null && $row->completed_at !== null)
            ->map(fn (DealStage $row): float => max(0, $row->started_at->diffInSeconds($row->completed_at)) / 3600);

        return $hours->isEmpty() ? null : round($hours->avg(), 1);
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $range
     */
    private function completedCount(?User $owner, array $range): int
    {
        return DealStage::query()
            ->where('stage', 'collection')
            ->where('status', 'done')
            ->where('completed_at', '>=', $range[0])
            ->where('completed_at', '<', $range[1])
            ->whereHas('deal', function (Builder $deal) use ($owner): void {
                $deal->where('status', '!=', 'cancelled');
                if ($owner !== null) {
                    $deal->where('sales_owner_user_id', $owner->getKey());
                }
            })
            ->count();
    }

    private function collected(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $cents = Payment::query()
            ->where('paid_at', '>=', $from->startOfDay())
            ->where('paid_at', '<', $to)
            ->whereIn('deal_id', Deal::query()->where('status', '!=', 'cancelled')->select('deal_id'))
            ->pluck('amount')
            ->sum(fn ($amount): int => (int) round((float) $amount * 100));

        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function waitingDeals(string $stage, bool $includeSignOff, ?User $forUser = null): array
    {
        $rows = $this->openRows($stage);
        if ($forUser !== null) {
            // An employee's list: their deals and the unclaimed ones (v7.5).
            $rows = $rows->filter(fn (array $item): bool => $item['row']->handler_user_id === null
                || (int) $item['row']->handler_user_id === (int) $forUser->getKey());
        }
    private function waitingDeals(string $stage, bool $includeSignOff): array
    {
        $rows = $this->openRows($stage);
        if ($includeSignOff) {
            $rows = $rows->concat($this->signOffRows($stage));
        }

        return $rows
            ->sortBy(fn (array $item): int => $item['since']->getTimestamp())
            ->take(self::NEEDS_ACTION_LIMIT)
            ->map(fn (array $item): array => $this->needsActionRow($item['row']->deal, $stage, $item['row']->status, $item['since'], $item['row']))
            ->map(fn (array $item): array => $this->needsActionRow($item['row']->deal, $stage, $item['row']->status, $item['since']))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeDeals(?User $owner): array
    {
        return Deal::query()
            ->with('stages')
            ->where('status', 'active')
            ->when($owner !== null, fn (Builder $query) => $query->where('sales_owner_user_id', $owner->getKey()))
            ->orderBy('imported_at')
            ->orderBy('deal_id')
            ->limit(self::NEEDS_ACTION_LIMIT)
            ->get()
            ->map(function (Deal $deal): array {
                $current = $deal->stages
                    ->reject(fn (DealStage $row): bool => in_array($row->status, ['done', 'not_required'], true))
                    ->sortBy(fn (DealStage $row): int => (int) array_search($row->stage, self::STAGE_ORDER, true))
                    ->first();

                return $this->needsActionRow(
                    $deal,
                    $current?->stage,
                    $current?->status,
                    CarbonImmutable::make($deal->imported_at) ?? $this->now,
                );
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function needsActionRow(Deal $deal, ?string $stage, ?string $status, CarbonImmutable $since, ?DealStage $row = null): array
    private function needsActionRow(Deal $deal, ?string $stage, ?string $status, CarbonImmutable $since): array
    {
        return [
            'deal_id' => $deal->deal_id,
            'deal_number' => $deal->deal_number,
            'client_name' => $deal->client_name,
            'stage' => $stage,
            'stage_status' => $status,
            'waiting_since' => $since->toISOString(),
            'waiting_days' => $this->daysSince($since),
            'handler_user_id' => $row?->handler_user_id === null ? null : (int) $row->handler_user_id,
            'handler_name' => $row?->handler?->name,
        ];
    }

    /**
     * Who handles the deals open at the stage (v7.5): every assigned employee,
     * plus the head when they handle any, by name; and the unclaimed count.
     *
     * @return array{unclaimed: int, people: list<array{user_id: int, name: string, open: int}>}
     */
    private function workload(User $head, string $stage): array
    {
        $open = $this->openRows($stage)->map(fn (array $item): DealStage => $item['row']);
        $counts = $open->whereNotNull('handler_user_id')->countBy(fn (DealStage $row): int => (int) $row->handler_user_id);

        $people = User::query()
            ->whereIn('id', StageAssignment::query()->where('stage', $stage)->select('user_id'))
            ->when($counts->has((int) $head->getKey()), fn (Builder $query) => $query->orWhere('id', $head->getKey()))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'user_id' => (int) $user->id,
                'name' => $user->name,
                'open' => (int) ($counts[(int) $user->id] ?? 0),
            ])
            ->values()
            ->all();

        return [
            'unclaimed' => $open->whereNull('handler_user_id')->count(),
            'people' => $people,
        ];
    }

    /**
     * @param  Collection<int, array{row: DealStage, since: CarbonImmutable}>  $rows
     * @return array<string, mixed>
     */
    private function waitingKpi(string $key, string $label, Collection $rows, int $targetDays): array
    {
        $oldest = $rows->min(fn (array $item): int => $item['since']->getTimestamp());
        $days = $oldest === null ? null : $this->daysSince(CarbonImmutable::createFromTimestamp($oldest));

        return $this->kpi(
            $key,
            $label,
            'count',
            $rows->count(),
            null,
            $days === null ? null : $this->plural($days, 'Oldest has waited %d day', 'Oldest has waited %d days'),
            $days !== null && $days > $targetDays,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, string $unit, int|float|string|null $value, int|float|string|null $previous, ?string $detail, bool $alert): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'unit' => $unit,
            'value' => $value,
            'previous' => $previous,
            'detail' => $detail,
            'alert' => $alert,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $kpis
     * @param  list<array<string, mixed>>  $needsAction
     * @return array<string, mixed>
     */
    private function response(?string $role, ?string $stage, ?bool $assigned, int $days, array $kpis, array $needsAction, ?array $workload = null): array
    private function response(?string $role, ?string $stage, ?bool $assigned, int $days, array $kpis, array $needsAction): array
    {
        return [
            'role' => $role,
            'stage' => $stage,
            'assigned' => $assigned,
            'period' => [
                'from' => $this->periodStart($days)->toISOString(),
                'to' => $this->now->toISOString(),
                'days' => $days,
            ],
            'kpis' => $kpis,
            'needs_action' => $needsAction,
            'workload' => $workload,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function sumMoney(Collection $rows, string $field): string
    {
        $cents = $rows->sum(fn (array $row): int => (int) round((float) $row[$field] * 100));

        return number_format($cents / 100, 2, '.', '');
    }

    private function daysSince(CarbonImmutable $since): int
    {
        return (int) max(0, floor($since->diffInSeconds($this->now) / 86400));
    }

    private function periodStart(int $days): CarbonImmutable
    {
        return $this->now->subDays($days);
    }

    private function plural(int $count, string $one, string $many): string
    {
        return sprintf($count === 1 ? $one : $many, $count);
    }

    private function targetDays(): int
    {
        return (int) config('order_tracking.dashboard.target_days', 2);
    }

    private function signOffDays(): int
    {
        return (int) config('order_tracking.dashboard.sign_off_days', 1);
    }
}
