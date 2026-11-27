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
        Schema::table('users', function (Blueprint $table) {
            $table->string('employee_code')->nullable()->unique();
            $table->string('phone', 40)->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
        });

        DB::table('users')
            ->where('role', 'sales')
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['employee_code' => 'EMP-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT)]);
                }
            });

        Schema::create('customer_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'user_id']);
        });

        DB::table('users')
            ->where('role', 'sales')
            ->whereNotNull('customer_id')
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                $now = now();
                $assignments = $users
                    ->map(fn ($user): array => [
                        'customer_id' => $user->customer_id,
                        'user_id' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all();

                DB::table('customer_user')->insertOrIgnore($assignments);
            });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('credit_balance', 14, 2)->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('returned_amount', 14, 2)->default(0);
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('delivery_address')->nullable();
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number')->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('total_amount', 14, 2);
            $table->decimal('invoice_adjustment', 14, 2);
            $table->decimal('customer_credit_amount', 14, 2)->default(0);
            $table->string('reason', 500);
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('sales_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->decimal('qty_base', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
            $table->index(['order_item_id', 'sales_return_id']);
        });

        Schema::create('customer_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 24);
            $table->decimal('amount', 14, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasReturnData = DB::table('sales_returns')->exists()
            || DB::table('customer_credit_transactions')->exists()
            || DB::table('customers')->where('credit_balance', '>', 0)->exists()
            || DB::table('orders')->where('returned_amount', '>', 0)->exists();
        $hasOrderContacts = DB::table('orders')->where(function ($query): void {
            $query->whereNotNull('contact_name')
                ->orWhereNotNull('contact_phone')
                ->orWhereNotNull('contact_email')
                ->orWhereNotNull('delivery_address');
        })->exists();
        $hasEmployeeDetails = DB::table('users')->where(function ($query): void {
            $query->whereNotNull('phone')
                ->orWhereNotNull('address')
                ->orWhere('is_active', false);
        })->exists();
        $hasMultipleOutletAssignments = DB::table('customer_user')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasReturnData || $hasOrderContacts || $hasEmployeeDetails || $hasMultipleOutletAssignments) {
            throw new RuntimeException('This migration contains live return, contact, employee or multi-outlet data. Use a forward migration instead of rolling it back.');
        }

        Schema::dropIfExists('customer_credit_transactions');
        Schema::dropIfExists('sales_return_items');
        Schema::dropIfExists('sales_returns');

        DB::table('customer_user')
            ->orderBy('customer_id')
            ->orderBy('user_id')
            ->get()
            ->each(function ($assignment): void {
                DB::table('users')
                    ->where('id', $assignment->user_id)
                    ->whereNull('customer_id')
                    ->update(['customer_id' => $assignment->customer_id]);
            });

        Schema::dropIfExists('customer_user');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'returned_amount',
                'contact_name',
                'contact_phone',
                'contact_email',
                'delivery_address',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('credit_balance');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['employee_code', 'phone', 'address', 'is_active']);
        });
    }
};
