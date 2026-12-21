<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\DealStageCompleted;
use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\Deal;
use App\Models\OrderTracking\DealStage;
use App\Models\OrderTracking\Payment;
use App\Models\OrderTracking\SalesInvoice;
use App\Models\OrderTracking\StageEvent;
use App\Models\User;
use App\Modules\OrderTracking\Chain\AmountLimit;
use App\Modules\OrderTracking\Chain\Certificate2307;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\InvoiceExists;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CollectionService
{
    private const RELATIONS = ['payments.paymentMode', 'payments.recorder', 'paymentTerm', 'deal'];

    public function recordPayment(Deal $deal, User $actor, array $data): array
    {
        return DB::transaction(function () use ($deal, $actor, $data): array {
            $stage = $this->lockStage($deal);
            $invoice = $this->lockInvoice($deal);

            $failure = (new ChainRunner([new InvoiceExists, new AmountLimit]))->run([
                'has_invoice' => $invoice !== null,
                'amount' => $data['amount'],
                'unpaid_amount' => $invoice === null ? '0' : $this->amounts($invoice)['unpaid_amount'],
            ]);

            if ($failure !== null) {
                return $this->recordFailure($deal, $actor, $failure->toArray());
            }

            $payment = Payment::create([
                ...$data,
                'invoice_id' => $invoice->invoice_id,
                'deal_id' => $deal->deal_id,
                'recorded_by' => $actor->getKey(),
            ]);

            $collection = $this->shape($invoice->fresh(self::RELATIONS));
            $paymentShape = collect($collection['payments'])->firstWhere('payment_id', $payment->payment_id);
            $this->writeEvent($deal, $actor, 'payment.recorded', [
                'payment_id' => $payment->payment_id,
                'amount' => $paymentShape['amount'],
                'paid_at' => $data['paid_at'],
                'status' => $collection['status'],
            ]);
            $this->completeIfPaid($deal, $stage, $actor, $invoice, $collection['status']);

            return [
                'payment' => $paymentShape,
                'collection' => $collection,
            ];
        });
    }

    public function record2307(Deal $deal, User $actor, string $receivedOn): array
    {
        return DB::transaction(function () use ($deal, $actor, $receivedOn): array {
            $stage = $this->lockStage($deal);
            $invoice = $this->lockInvoice($deal);

            $failure = (new ChainRunner([new InvoiceExists, new Certificate2307]))->run([
                'has_invoice' => $invoice !== null,
                'withholding_amount' => $invoice?->withholding_amount,
                'received_on' => $invoice?->cert_2307_received_on,
            ]);

            if ($failure !== null) {
                return $this->recordFailure($deal, $actor, $failure->toArray());
            }

            $invoice->update(['cert_2307_received_on' => $receivedOn]);

            $collection = $this->shape($invoice->fresh(self::RELATIONS));
            $this->writeEvent($deal, $actor, 'collection.2307_received', [
                'received_on' => $receivedOn,
                'status' => $collection['status'],
            ]);
            $this->completeIfPaid($deal, $stage, $actor, $invoice, $collection['status']);

            return ['collection' => $collection];
        });
    }

    public function show(Deal $deal): ?array
    {
        $invoice = SalesInvoice::query()->with(self::RELATIONS)->where('deal_id', $deal->deal_id)->first();

        return $invoice === null ? null : $this->shape($invoice);
    }

    public function unpaidReport(User $actor, string $asOf): array
    {
        // shortcut: status is derived in PHP over every issued invoice; move it to SQL if the list gets slow.
        return SalesInvoice::query()
            ->with([...self::RELATIONS, 'deliveryReceipt'])
            ->where('status', 'issued')
            ->whereIn('deal_id', Deal::scopeVisibleTo(Deal::query(), $actor)
                ->where('status', '!=', 'cancelled')
                ->select('deal_id'))
            ->get()
            ->map(function (SalesInvoice $invoice) use ($asOf): array {
                $amounts = $this->amounts($invoice);
                $status = $this->status($invoice, $amounts);
                $dueDate = $this->dueDate($invoice);

                return [
                    'deal_id' => $invoice->deal_id,
                    'deal_number' => $invoice->deal->deal_number,
                    'customer' => $invoice->deal->client_name,
                    'status' => $status,
                    'invoice_number' => $invoice->invoice_number,
                    'document_type' => $invoice->document_type,
                    'dr_number' => $invoice->deliveryReceipt?->dr_number,
                    'sales_date' => $invoice->si_date->format('Y-m-d'),
                    'credit_term' => $invoice->paymentTerm?->name,
                    'due_date' => $dueDate,
                    'credit_amount' => $amounts['amount_due'],
                    'paid' => $amounts['paid_amount'],
                    'unpaid' => $amounts['unpaid_amount'],
                    'salesman' => $invoice->deal->sales_agent,
                    'remarks' => $this->sortedPayments($invoice)->first()?->remarks,
                    'cert_2307_status' => $this->certStatus($invoice),
                    'aging' => $this->aging($status, $dueDate, $asOf),
                    'invoice_id' => $invoice->invoice_id,
                ];
            })
            ->reject(fn (array $row): bool => $row['status'] === 'paid')
            ->sortBy([['due_date', 'asc'], ['invoice_id', 'asc']])
            ->map(function (array $row): array {
                unset($row['invoice_id']);

                return $row;
            })
            ->values()
            ->all();
    }

    private function shape(SalesInvoice $invoice): array
    {
        $amounts = $this->amounts($invoice);
        $status = $this->status($invoice, $amounts);
        $dueDate = $this->dueDate($invoice);
        $payments = $this->sortedPayments($invoice);

        return [
            'invoice_id' => $invoice->invoice_id,
            'invoice_number' => $invoice->invoice_number,
            'document_type' => $invoice->document_type,
            'si_date' => $invoice->si_date->format('Y-m-d'),
            'payment_term' => $invoice->paymentTerm?->name,
            'due_date' => $dueDate,
            ...$amounts,
            'latest_payment_date' => $payments->first()?->paid_at->format('Y-m-d'),
            'cert_2307_received_on' => $invoice->cert_2307_received_on?->format('Y-m-d'),
            'cert_2307_status' => $this->certStatus($invoice),
            'status' => $status,
            'aging' => $this->aging($status, $dueDate, now()->format('Y-m-d')),
            'sales_agent' => $invoice->deal->sales_agent,
            'payments' => $payments->map(fn (Payment $payment): array => [
                'payment_id' => $payment->payment_id,
                'amount' => (string) $payment->amount,
                'payment_mode' => $payment->paymentMode?->name,
                'paid_at' => $payment->paid_at->format('Y-m-d'),
                'collection_receipt_number' => $payment->collection_receipt_number,
                'reference_no' => $payment->reference_no,
                'bank' => $payment->bank,
                'card_term' => $payment->card_term,
                'approval_code' => $payment->approval_code,
                'cheque_date' => $payment->cheque_date?->format('Y-m-d'),
                'remarks' => $payment->remarks,
                'recorded_by' => ['id' => $payment->recorder->id, 'name' => $payment->recorder->name],
            ])->values()->all(),
        ];
    }

    /** @return array{amount_due: string, withholding_amount: string, paid_amount: string, unpaid_amount: string} */
    private function amounts(SalesInvoice $invoice): array
    {
        $cents = fn ($value): int => (int) round((float) $value * 100);
        $due = $cents($invoice->total);
        $paid = $invoice->payments->sum(fn (Payment $payment): int => $cents($payment->amount));
        $money = fn (int $value): string => number_format($value / 100, 2, '.', '');

        return [
            'amount_due' => $money($due),
            'withholding_amount' => $money($cents($invoice->withholding_amount)),
            'paid_amount' => $money($paid),
            'unpaid_amount' => $money(max(0, $due - $paid)),
        ];
    }

    private function status(SalesInvoice $invoice, array $amounts): string
    {
        return match (true) {
            $invoice->payments->isEmpty() => 'unpaid',
            (float) $amounts['unpaid_amount'] === 0.0 && $this->certStatus($invoice) !== 'pending' => 'paid',
            default => 'partial',
        };
    }

    private function certStatus(SalesInvoice $invoice): string
    {
        return match (true) {
            (float) $invoice->withholding_amount === 0.0 => 'not_required',
            $invoice->cert_2307_received_on !== null => 'received',
            default => 'pending',
        };
    }

    private function dueDate(SalesInvoice $invoice): string
    {
        return $invoice->si_date->copy()->addDays($invoice->paymentTerm?->days ?? 0)->format('Y-m-d');
    }

    private function aging(string $status, string $dueDate, string $asOf): ?string
    {
        if ($status === 'paid') {
            return null;
        }

        $days = (int) Carbon::parse($asOf)->diffInDays(Carbon::parse($dueDate), false);

        return match (true) {
            $days < 0 => abs($days).' DAYS OVERDUE',
            $days === 0 => 'DUE TODAY',
            default => $days.' DAYS BEFORE DUE',
        };
    }

    private function sortedPayments(SalesInvoice $invoice)
    {
        return $invoice->payments->sortBy([['paid_at', 'desc'], ['payment_id', 'desc']])->values();
    }

    private function completeIfPaid(Deal $deal, DealStage $stage, User $actor, SalesInvoice $invoice, string $status): void
    {
        if ($status !== 'paid') {
            return;
        }

        $stage->forceFill(['status' => 'done', 'completed_at' => now()])->save();
        $deal->forceFill(['status' => 'completed'])->save();

        $payload = ['invoice_id' => $invoice->invoice_id];
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'collection',
            'event_type' => 'collection.completed',
            'actor_user_id' => $actor->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(function () use ($deal, $stage, $actor, $payload): void {
            event(new DealStageCompleted($deal, $stage, $actor, 'collection.completed', $payload));
        });
    }

    private function lockStage(Deal $deal): DealStage
    {
        $stage = $deal->stages()->where('stage', 'collection')->lockForUpdate()->firstOrFail();
        abort_if($stage->status !== 'in_progress', 403);

        return $stage;
    }

    private function lockInvoice(Deal $deal): ?SalesInvoice
    {
        return SalesInvoice::query()
            ->with(self::RELATIONS)
            ->where('deal_id', $deal->deal_id)
            ->where('status', 'issued')
            ->lockForUpdate()
            ->first();
    }

    private function writeEvent(Deal $deal, User $actor, string $type, array $payload): void
    {
        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'collection',
            'event_type' => $type,
            'actor_user_id' => $actor->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(function () use ($deal, $actor, $type, $payload): void {
            event(new TrackingActionCompleted($deal, 'collection', $actor, $type, $payload));
        });
    }

    private function recordFailure(Deal $deal, User $actor, array $failure): array
    {
        $this->writeEvent($deal, $actor, 'check.failed', $failure);

        return ['failure' => $failure];
    }
}
