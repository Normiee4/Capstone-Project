<?php

use App\Modules\OrderTracking\Services\TextSanitizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers', 'supplier_id')->restrictOnDelete();
            $table->boolean('ewt')->default(false);
            $table->date('request_date')->nullable();
            $table->foreignId('encoded_by')->nullable()->constrained('users', 'id')->nullOnDelete();
            $table->unsignedInteger('delivery_days')->nullable();
            $table->text('ship_to')->nullable();
            $table->boolean('po_paid')->default(false);
            $table->string('salesperson_name', 255)->nullable();
            $table->text('deal_remark')->nullable();
            $table->text('long_description')->nullable();
        });

        $this->linkSuppliers();

        DB::table('purchase_orders')->where('source_type', 'reserved')->update([
            'source_type' => 'customer_order',
            'long_description' => 'Created as a "reserved" PO before spec v2.0.',
        ]);

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('supplier_name');
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_id')->nullable()->change();
            $table->enum('source_type', ['customer_order', 'restock'])->change();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->renameColumn('product_name', 'description');
            $table->renameColumn('quantity', 'quantity_ordered');
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->constrained('products', 'product_id')->restrictOnDelete();
            $table->decimal('total', 15, 2)->default(0);
            $table->unsignedInteger('quantity_received')->default(0);
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_item_id')->nullable()->change();
        });

        DB::table('purchase_order_items')->update([
            'total' => DB::raw('quantity_ordered * unit_cost'),
            'quantity_received' => DB::raw(
                '(select coalesce(sum(rri.quantity_received), 0) from receiving_report_items rri'
                .' where rri.po_item_id = purchase_order_items.po_item_id)',
            ),
        ]);
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->whereNull('deal_id')->exists()) {
            throw new RuntimeException('Cannot undo the purchase order rework while restock POs exist.');
        }

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn(['product_id', 'total', 'quantity_received']);
            $table->renameColumn('description', 'product_name');
            $table->renameColumn('quantity_ordered', 'quantity');
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_item_id')->nullable(false)->change();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('supplier_name', 255)->nullable();
        });
        DB::table('purchase_orders')->update([
            'supplier_name' => DB::raw(
                '(select s.name from suppliers s where s.supplier_id = purchase_orders.supplier_id)',
            ),
        ]);

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['supplier_id']);
            $table->dropForeign(['encoded_by']);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn([
                'supplier_id', 'ewt', 'request_date', 'encoded_by', 'delivery_days', 'ship_to',
                'po_paid', 'salesperson_name', 'deal_remark', 'long_description',
            ]);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('deal_id')->nullable(false)->change();
            $table->enum('source_type', ['customer_order', 'restock', 'reserved'])->change();
        });
    }

    /**
     * Creates one supplier per distinct free-text name and links its POs.
     */
    private function linkSuppliers(): void
    {
        $supplierIds = [];
        $lastCode = (string) DB::table('suppliers')->max('supplier_code');
        $number = (int) substr($lastCode, 2);

        foreach (DB::table('purchase_orders')->orderBy('po_id')->get(['po_id', 'supplier_name']) as $po) {
            $name = TextSanitizer::sanitize((string) $po->supplier_name);
            if ($name === '') {
                continue;
            }

            $supplierIds[mb_strtolower($name)] ??= DB::table('suppliers')->insertGetId([
                'supplier_code' => sprintf('SU%08d', ++$number),
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'supplier_id');

            DB::table('purchase_orders')->where('po_id', $po->po_id)->update([
                'supplier_id' => $supplierIds[mb_strtolower($name)],
            ]);
        }
    }
};
