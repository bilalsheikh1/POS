<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReceivablesController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();
        abort_if(! $isAdmin && ! $user->customers()->exists(), 403);

        $customers = Customer::query()
            ->whereIn('customer_type', ['restaurant', 'shop'])
            ->when(! $isAdmin, fn ($query) => $query->whereIn('id', $user->customers()->select('customers.id')))
            ->withSum([
                'orders as credit_sales_total' => fn ($query) => $query
                    ->where('payment_method', 'credit')
                    ->where('approval_status', 'approved')
                    ->whereIn('payment_status', ['unpaid', 'partial'])
                    ->where('status', '!=', 'cancelled'),
            ], 'total')
            ->withSum([
                'orders as credit_paid_total' => fn ($query) => $query
                    ->where('payment_method', 'credit')
                    ->where('approval_status', 'approved')
                    ->whereIn('payment_status', ['unpaid', 'partial'])
                    ->where('status', '!=', 'cancelled'),
            ], 'paid_amount')
            ->withSum([
                'orders as credit_returned_total' => fn ($query) => $query
                    ->where('payment_method', 'credit')
                    ->where('approval_status', 'approved')
                    ->whereIn('payment_status', ['unpaid', 'partial'])
                    ->where('status', '!=', 'cancelled'),
            ], 'returned_amount')
            ->withCount([
                'orders as outstanding_orders_count' => fn ($query) => $query
                    ->where('payment_method', 'credit')
                    ->where('approval_status', 'approved')
                    ->whereIn('payment_status', ['unpaid', 'partial'])
                    ->where('status', '!=', 'cancelled'),
            ])
            ->orderBy('name')
            ->get();

        $outstandingQuery = Order::query()
            ->where('payment_method', 'credit')
            ->where('approval_status', 'approved')
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('customer_id')
            ->when(! $isAdmin, fn ($query) => $query->whereIn('customer_id', $user->customers()->select('customers.id')));
        $totalOutstanding = (float) (clone $outstandingQuery)->sum(DB::raw('total - paid_amount - returned_amount'));
        $orders = (clone $outstandingQuery)
            ->with(['customer', 'branch'])
            ->oldest()
            ->paginate(25);

        return view('admin.receivables', [
            'customers' => $customers,
            'orders' => $orders,
            'totalOutstanding' => $totalOutstanding,
        ]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user->isAdmin() && ! $user->customers()->exists(), 403);
        abort_unless($user->isAdmin() || $user->customers()->whereKey($order->customer_id)->exists(), 404);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'method' => ['required', 'in:cash,card,bank_transfer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($data, $order, $user): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->payment_method !== 'credit'
                || $lockedOrder->approval_status !== 'approved'
                || ! in_array($lockedOrder->payment_status, ['unpaid', 'partial'], true)
                || $lockedOrder->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'amount' => 'This order does not have a recoverable credit balance.',
                ]);
            }

            $balanceDue = $lockedOrder->balance_due;

            if ((float) $data['amount'] > $balanceDue) {
                throw ValidationException::withMessages([
                    'amount' => 'Recovery amount cannot exceed the remaining balance.',
                ]);
            }

            $newPaidAmount = round((float) $lockedOrder->paid_amount + (float) $data['amount'], 2);

            OrderPayment::query()->create([
                'order_id' => $lockedOrder->id,
                'received_by' => $user->id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'received_at' => now(),
            ]);

            $lockedOrder->update([
                'paid_amount' => $newPaidAmount,
                'payment_status' => $newPaidAmount + (float) $lockedOrder->returned_amount >= (float) $lockedOrder->total ? 'paid' : 'partial',
            ]);
        });

        return redirect()->route('admin.receivables.index')->with('success', 'Recovery saved and outstanding balance updated.');
    }
}
