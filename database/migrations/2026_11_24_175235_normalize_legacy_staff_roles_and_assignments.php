<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'staff')
            ->update(['role' => 'sales']);

        DB::table('users')
            ->where('role', 'sales')
            ->whereNull('employee_code')
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'employee_code' => 'EMP-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
                        ]);
                }
            });

        DB::table('users')
            ->where('role', 'sales')
            ->whereNotNull('customer_id')
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                $now = now();
                $assignments = $users
                    ->map(fn ($user): array => [
                        'user_id' => $user->id,
                        'customer_id' => $user->customer_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                    ->all();

                DB::table('customer_user')->insertOrIgnore($assignments);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Legacy staff normalization cannot be safely reversed. Add a forward migration instead.');
    }
};
