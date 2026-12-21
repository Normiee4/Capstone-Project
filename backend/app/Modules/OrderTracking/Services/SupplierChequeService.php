<?php

namespace App\Modules\OrderTracking\Services;

use App\Events\TrackingActionCompleted;
use App\Models\OrderTracking\PurchaseOrder;
use App\Models\OrderTracking\StageEvent;
use App\Models\OrderTracking\SupplierCheque;
use App\Models\User;
use App\Modules\OrderTracking\Chain\ChainRunner;
use App\Modules\OrderTracking\Chain\ChequeAmount;
use App\Modules\OrderTracking\Chain\PoChequeable;
use Illuminate\Support\Facades\DB;

class SupplierChequeService
{
    private const ONES = [
        '', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN',
        'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN',
    ];

    private const TENS = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];

    private const SCALES = ['', 'THOUSAND', 'MILLION', 'BILLION', 'TRILLION'];

    /** @return array{failure: array}|array */
    public function create(PurchaseOrder $po, User $actor, array $data): array
    {
        return DB::transaction(function () use ($po, $actor, $data): array {
            $po = PurchaseOrder::query()->with('supplier')->lockForUpdate()->findOrFail($po->po_id);

            $failure = (new ChainRunner([new PoChequeable, new ChequeAmount]))->run([
                'status' => $po->status,
                'amount_cents' => self::cents($data['amount']),
                'po_total_cents' => $po->items()->get()->sum(fn ($item): int => self::cents($item->total)),
                'paid_cents' => SupplierCheque::where('po_id', $po->po_id)->get()
                    ->sum(fn (SupplierCheque $cheque): int => self::cents($cheque->amount)),
            ]);

            if ($failure !== null) {
                $this->record($po, $actor, 'check.failed', $failure->toArray());

                return ['failure' => $failure->toArray()];
            }

            $cheque = SupplierCheque::create([
                ...$data,
                'po_id' => $po->po_id,
                'payee' => $po->supplier->name,
                'created_by' => $actor->getKey(),
            ])->refresh();

            $this->record($po, $actor, 'cheque.created', ['cheque_id' => $cheque->cheque_id, 'amount' => $cheque->amount]);

            return $this->shape($cheque);
        });
    }

    public function index(PurchaseOrder $po): array
    {
        return SupplierCheque::query()->where('po_id', $po->po_id)->orderBy('cheque_id')->get()
            ->map(fn (SupplierCheque $cheque): array => $this->shape($cheque))
            ->all();
    }

    public function printShape(SupplierCheque $cheque): array
    {
        return [...$this->shape($cheque), 'amount_in_words' => self::amountInWords($cheque->amount)];
    }

    public function shape(SupplierCheque $cheque): array
    {
        return [
            'cheque_id' => $cheque->cheque_id,
            'po_id' => $cheque->po_id,
            'po_number' => $cheque->purchaseOrder->po_number,
            'cheque_number' => $cheque->cheque_number,
            'cheque_date' => $cheque->cheque_date->format('Y-m-d'),
            'bank' => $cheque->bank,
            'payee' => $cheque->payee,
            'amount' => $cheque->amount,
            'created_by' => ['id' => $cheque->creator->id, 'name' => $cheque->creator->name],
            'created_at' => $cheque->created_at?->toISOString(),
        ];
    }

    /** "12345.50" becomes "TWELVE THOUSAND THREE HUNDRED FORTY-FIVE PESOS AND 50/100 ONLY". */
    public static function amountInWords(string $amount): string
    {
        $cents = self::cents($amount);
        $pesos = intdiv($cents, 100);

        $words = [];
        for ($scale = 0; $pesos > 0; $scale++, $pesos = intdiv($pesos, 1000)) {
            if ($pesos % 1000 > 0) {
                array_unshift($words, trim(self::belowThousand($pesos % 1000).' '.self::SCALES[$scale]));
            }
        }

        return sprintf('%s PESOS AND %02d/100 ONLY', $words === [] ? 'ZERO' : implode(' ', $words), $cents % 100);
    }

    private static function belowThousand(int $number): string
    {
        $words = $number >= 100 ? [self::ONES[intdiv($number, 100)].' HUNDRED'] : [];
        $rest = $number % 100;
        if ($rest >= 20) {
            $words[] = self::TENS[intdiv($rest, 10)].($rest % 10 > 0 ? '-'.self::ONES[$rest % 10] : '');
        } elseif ($rest > 0) {
            $words[] = self::ONES[$rest];
        }

        return implode(' ', $words);
    }

    private static function cents(string|float $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Restock POs have no deal, so they leave no stage history. */
    private function record(PurchaseOrder $po, User $actor, string $type, array $payload): void
    {
        $deal = $po->deal;
        if ($deal === null) {
            return;
        }

        StageEvent::create([
            'deal_id' => $deal->deal_id,
            'stage' => 'purchasing',
            'event_type' => $type,
            'actor_user_id' => $actor->getKey(),
            'payload' => $payload,
        ]);

        DB::afterCommit(fn () => event(new TrackingActionCompleted($deal, 'purchasing', $actor, $type, $payload)));
    }
}
