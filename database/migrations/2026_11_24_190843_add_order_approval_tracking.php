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
        Schema::table('orders', function (Blueprint $table) {
            $table->string('approval_status', 24)->default('pending');
            $table->text('approval_comment')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['approval_status', 'created_at'], 'orders_approval_date_idx');
        });

        DB::table('orders')->update(['approval_status' => 'approved']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('orders')
            ->where('approval_status', '!=', 'approved')
            ->orWhereNotNull('approval_comment')
            ->orWhereNotNull('reviewed_by')
            ->orWhereNotNull('reviewed_at')
            ->exists()) {
            throw new RuntimeException('Order approval decisions are in use. Use a forward migration instead of rolling them back.');
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_approval_date_idx');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['approval_status', 'approval_comment', 'reviewed_at']);
        });
    }
};
