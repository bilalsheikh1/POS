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
        Schema::table('customers', function (Blueprint $table) {
            $table->string('customer_type', 24)->default('individual')->index();
            $table->decimal('credit_limit', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 24)->default('sales')->index();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::table('users')
            ->where('email', 'admin@snap.local')
            ->update(['role' => 'admin']);

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('paid_amount', 14, 2)->default(0);
        });

        DB::table('orders')
            ->where('payment_status', 'paid')
            ->update(['paid_amount' => DB::raw('total')]);

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 24);
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();
            $table->index(['order_id', 'received_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_payments');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('paid_amount');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn('role');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['customer_type', 'credit_limit', 'is_active']);
        });
    }
};
