<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_cost_base', 12, 2)->nullable();
            $table->boolean('cost_is_estimated')->default(false);
        });

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->decimal('unit_cost_base', 12, 2)->nullable();
            $table->boolean('cost_is_estimated')->default(false);
        });

        DB::table('order_items')->orderBy('id')->chunkById(500, function ($items): void {
            $costs = DB::table('variants')
                ->whereIn('id', $items->pluck('variant_id')->unique())
                ->pluck('cost_price', 'id');

            foreach ($items as $item) {
                $cost = $costs->get($item->variant_id);

                if ($cost !== null) {
                    DB::table('order_items')
                        ->where('id', $item->id)
                        ->update([
                            'unit_cost_base' => $cost,
                            'cost_is_estimated' => true,
                        ]);
                }
            }
        });

        DB::table('sales_return_items')->orderBy('id')->chunkById(500, function ($items): void {
            $orderItems = DB::table('order_items')
                ->whereIn('id', $items->pluck('order_item_id')->unique())
                ->get(['id', 'unit_cost_base', 'cost_is_estimated'])
                ->keyBy('id');

            foreach ($items as $item) {
                $orderItem = $orderItems->get($item->order_item_id);

                if ($orderItem !== null) {
                    DB::table('sales_return_items')
                        ->where('id', $item->id)
                        ->update([
                            'unit_cost_base' => $orderItem->unit_cost_base,
                            'cost_is_estimated' => $orderItem->cost_is_estimated,
                        ]);
                }
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('created_at', 'orders_report_date_idx');
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->index('created_at', 'sales_returns_report_date_idx');
        });

        Schema::table('order_payments', function (Blueprint $table) {
            $table->index('received_at', 'order_payments_report_date_idx');
        });

        Schema::create('business_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('category', 80);
            $table->string('description')->nullable();
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['expense_date', 'branch_id', 'customer_id'], 'business_expenses_report_filters_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('business_expenses')->exists()
            || DB::table('order_items')->whereNotNull('unit_cost_base')->exists()
            || DB::table('sales_return_items')->whereNotNull('unit_cost_base')->exists()) {
            throw new RuntimeException('Financial report data is in use. Use a forward migration instead of rolling it back.');
        }

        Schema::dropIfExists('business_expenses');

        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropIndex('order_payments_report_date_idx');
        });

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropIndex('sales_returns_report_date_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_report_date_idx');
        });

        Schema::table('sales_return_items', function (Blueprint $table) {
            $table->dropColumn(['unit_cost_base', 'cost_is_estimated']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['unit_cost_base', 'cost_is_estimated']);
        });
    }
};
