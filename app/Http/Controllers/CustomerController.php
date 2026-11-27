<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Variant;
use App\Models\VariantUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(): View
    {
        return view('admin.customers', [
            'customers' => Customer::query()
                ->whereIn('customer_type', ['restaurant', 'shop'])
                ->with(['staff', 'prices.variant.product', 'prices.unit'])
                ->withSum([
                    'orders as credit_sales_total' => fn ($query) => $query->whereIn('payment_status', ['unpaid', 'partial'])
                        ->where('approval_status', 'approved')
                        ->where('status', '!=', 'cancelled')
                        ->where('payment_method', 'credit'),
                ], 'total')
                ->withSum([
                    'orders as credit_paid_total' => fn ($query) => $query->whereIn('payment_status', ['unpaid', 'partial'])
                        ->where('approval_status', 'approved')
                        ->where('status', '!=', 'cancelled')
                        ->where('payment_method', 'credit'),
                ], 'paid_amount')
                ->withSum([
                    'orders as credit_returned_total' => fn ($query) => $query->whereIn('payment_status', ['unpaid', 'partial'])
                        ->where('approval_status', 'approved')
                        ->where('status', '!=', 'cancelled')
                        ->where('payment_method', 'credit'),
                ], 'returned_amount')
                ->orderBy('name')
                ->get(),
            'variants' => Variant::query()->with(['product', 'unitOptions.unit'])->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'customer_type' => ['required', Rule::in(['restaurant', 'shop'])],
            'phone' => ['nullable', 'string', 'max:40', 'unique:customers,phone'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        Customer::query()->create($data + ['is_active' => true]);

        return redirect()->route('admin.customers.index')->with('success', 'Restaurant/shop account added.');
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'customer_type' => ['required', Rule::in(['restaurant', 'shop'])],
            'phone' => ['nullable', 'string', 'max:40', Rule::unique('customers', 'phone')->ignore($customer->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'is_active' => ['required', 'boolean'],
        ]);

        $customer->update($data);

        return redirect()->route('admin.customers.index')->with('success', 'Outlet account updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        abort_unless(in_array($customer->customer_type, ['restaurant', 'shop'], true), 404);

        DB::transaction(function () use ($customer): void {
            $lockedCustomer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($lockedCustomer->orders()->exists()
                || $lockedCustomer->creditTransactions()->exists()
                || $lockedCustomer->expenses()->exists()
                || $lockedCustomer->staff()->exists()) {
                throw ValidationException::withMessages([
                    'customer' => 'This outlet has sales, credit history, expenses, or assigned staff and cannot be deleted. Set it to inactive instead.',
                ]);
            }

            $lockedCustomer->delete();
        });

        return redirect()->route('admin.customers.index')->with('success', 'Outlet account deleted.');
    }

    public function storePrice(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless(in_array($customer->customer_type, ['restaurant', 'shop'], true), 404);

        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:variants,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'rate' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        if (! VariantUnit::query()
            ->where('variant_id', $data['variant_id'])
            ->where('unit_id', $data['unit_id'])
            ->exists()) {
            throw ValidationException::withMessages([
                'unit_id' => 'Choose a selling unit configured for this product.',
            ]);
        }

        CustomerPrice::query()->updateOrCreate(
            [
                'customer_id' => $customer->id,
                'variant_id' => $data['variant_id'],
                'unit_id' => $data['unit_id'],
            ],
            ['rate' => $data['rate']],
        );

        return redirect()->route('admin.customers.index')->with('success', 'Outlet-specific product price saved.');
    }

    public function destroyPrice(Customer $customer, CustomerPrice $price): RedirectResponse
    {
        abort_unless(in_array($customer->customer_type, ['restaurant', 'shop'], true), 404);
        abort_unless($price->customer_id === $customer->id, 404);

        $price->delete();

        return redirect()->route('admin.customers.index')->with('success', 'Outlet-specific price removed.');
    }
}
