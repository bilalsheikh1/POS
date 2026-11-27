<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        return view('admin.staff', [
            'staff' => User::query()->whereIn('role', ['sales', 'staff'])->with('customers')->orderBy('name')->get(),
            'customers' => Customer::query()
                ->where('is_active', true)
                ->whereIn('customer_type', ['restaurant', 'shop'])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'distinct', $this->activeOutletRule()],
        ]);

        DB::transaction(function () use ($data): void {
            $staff = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'sales',
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'is_active' => true,
            ]);
            $staff->update([
                'employee_code' => 'EMP-'.str_pad((string) $staff->id, 6, '0', STR_PAD_LEFT),
                'customer_id' => $data['customer_ids'][0],
            ]);
            $staff->customers()->sync($data['customer_ids']);
        });

        return redirect()->route('admin.staff.index')->with('success', 'Staff account created and assigned to the selected outlets.');
    }

    public function updateAssignment(Request $request, User $staff): RedirectResponse
    {
        abort_unless($staff->isSales(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'is_active' => ['required', 'boolean'],
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'distinct', $this->activeOutletRule()],
        ]);

        DB::transaction(function () use ($staff, $data): void {
            $updates = [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'is_active' => $data['is_active'],
                'customer_id' => $data['customer_ids'][0],
            ];

            if (filled($data['password'] ?? null)) {
                $updates['password'] = $data['password'];
            }

            $staff->update($updates);
            $staff->customers()->sync($data['customer_ids']);
        });

        return redirect()
            ->to(route('admin.staff.index').'#staff-'.$staff->id)
            ->with('success', 'Staff details and outlet assignments updated.');
    }

    public function destroy(User $staff): RedirectResponse
    {
        abort_unless($staff->isSales(), 404);

        foreach ([
            ['orders', 'created_by'],
            ['order_payments', 'received_by'],
            ['stock_movements', 'created_by'],
            ['stock_receipts', 'created_by'],
            ['stock_transfers', 'created_by'],
            ['sales_returns', 'processed_by'],
            ['customer_credit_transactions', 'created_by'],
            ['business_expenses', 'created_by'],
        ] as [$table, $column]) {
            if (DB::table($table)->where($column, $staff->id)->exists()) {
                throw ValidationException::withMessages([
                    'staff' => 'This employee has recorded activity and cannot be permanently deleted. Set the account to inactive instead.',
                ]);
            }
        }

        $staff->delete();

        return redirect()->route('admin.staff.index')->with('success', 'Staff account deleted.');
    }

    private function activeOutletRule(): Exists
    {
        return Rule::exists('customers', 'id')->where(fn ($query) => $query
            ->where('is_active', true)
            ->whereIn('customer_type', ['restaurant', 'shop']));
    }
}
