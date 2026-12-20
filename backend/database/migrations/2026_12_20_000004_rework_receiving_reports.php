<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameStatus('complete', 'posted', ['active', 'partial', 'posted']);

        Schema::table('receiving_reports', function (Blueprint $table) {
            $table->string('supplier_invoice_number', 100)->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
        });
        DB::table('receiving_reports')->update(['posted_at' => DB::raw('created_at')]);

        Schema::table('receiving_report_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
        });
        DB::table('receiving_report_items')->update([
            'unit_cost' => DB::raw(
                '(select poi.unit_cost from purchase_order_items poi'
                .' where poi.po_item_id = receiving_report_items.po_item_id)',
            ),
        ]);
        DB::table('receiving_report_items')->update(['total' => DB::raw('quantity_received * unit_cost')]);

        // Serials on restock POs have no deal.
        Schema::table('item_serials', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_id')->nullable()->change();
        });

        $this->fillStock();
    }

    public function down(): void
    {
        if (DB::table('item_serials')->whereNull('deal_id')->exists()) {
            throw new RuntimeException('Cannot undo the receiving rework while restock serials exist.');
        }

        // The old schema would count an active report as received.
        DB::table('receiving_reports')->where('status', 'active')->delete();
        DB::table('products')->update(['quantity_on_hand' => 0]);

        Schema::table('item_serials', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_id')->nullable(false)->change();
        });
        Schema::table('receiving_report_items', function (Blueprint $table) {
            $table->dropColumn(['unit_cost', 'total']);
        });
        Schema::table('receiving_reports', function (Blueprint $table) {
            $table->dropForeign(['posted_by']);
        });
        Schema::table('receiving_reports', function (Blueprint $table) {
            $table->dropColumn(['supplier_invoice_number', 'posted_by', 'posted_at']);
        });

        $this->renameStatus('posted', 'complete', ['partial', 'complete']);
    }

    /**
     * Allows the old and new name together while the rows are renamed.
     *
     * @param  list<string>  $allowed
     */
    private function renameStatus(string $from, string $to, array $allowed): void
    {
        Schema::table('receiving_reports', function (Blueprint $table) {
            $table->enum('status', ['active', 'partial', 'complete', 'posted'])->change();
        });
        DB::table('receiving_reports')->where('status', $from)->update(['status' => $to]);
        Schema::table('receiving_reports', function (Blueprint $table) use ($allowed) {
            $table->enum('status', $allowed)->change();
        });
    }

    /**
     * Counts goods received before stock was tracked, unless already delivered.
     */
    private function fillStock(): void
    {
        $received = DB::table('receiving_report_items as rri')
            ->join('purchase_order_items as poi', 'poi.po_item_id', '=', 'rri.po_item_id')
            ->join('purchase_orders as po', 'po.po_id', '=', 'poi.po_id')
            ->whereNotNull('poi.product_id')
            ->whereNotExists(fn ($query) => $query->from('deal_stages')
                ->whereColumn('deal_stages.deal_id', 'po.deal_id')
                ->where('deal_stages.stage', 'delivery')
                ->where('deal_stages.status', 'done'))
            ->groupBy('poi.product_id')
            ->selectRaw('poi.product_id, sum(rri.quantity_received) as quantity')
            ->pluck('quantity', 'product_id');

        foreach ($received as $productId => $quantity) {
            DB::table('products')->where('product_id', $productId)->increment('quantity_on_hand', (int) $quantity);
        }
    }
};
