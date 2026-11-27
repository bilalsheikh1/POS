<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerCreditTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing('customers');
        abort_if(! $user->isAdmin() && ! $user->customers()->exists(), 403);

        $filters = $request->validate([
            'approval_status' => ['nullable', 'in:pending,approved,rejected'],
        ]);
        $orderQuery = Order::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereIn('customer_id', $user->customers()->select('customers.id')))
            ->with(['customer', 'branch', 'items'])
            ->latest();
        $pendingApprovalCount = (clone $orderQuery)->where('approval_status', 'pending')->count();
        $orders = (clone $orderQuery)
            ->when($filters['approval_status'] ?? null, fn ($query, $status) => $query->where('approval_status', $status))
            ->limit(100)
            ->get();

        return view('admin.orders', [
            'orders' => $orders,
            'approvalFilter' => $filters['approval_status'] ?? '',
            'pendingApprovalCount' => $pendingApprovalCount,
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        $this->authorizeOrderAccess($request, $order);

        return view('admin.order-show', ['order' => $order->load([
            'items.unit',
            'items.salesReturnItems',
            'branch',
            'customer',
            'createdBy',
            'reviewedBy',
            'payments.receivedBy',
            'salesReturns.processedBy',
            'creditTransactions.createdBy',
        ])]);
    }

    public function updateStatus(Request $request, Order $order, InventoryService $inventory): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $data = $request->validate([
            'status' => ['required', 'in:processing,completed,cancelled'],
        ]);

        DB::transaction(function () use ($data, $order, $inventory, $request): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->approval_status !== 'approved'
                || $lockedOrder->source !== 'online'
                || ! in_array($lockedOrder->status, ['pending', 'processing'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only approved pending or processing online orders can be updated.',
                ]);
            }

            if ($data['status'] === 'cancelled') {
                $this->restoreCancelledOrder($lockedOrder, $inventory, $request->user());
            }

            $lockedOrder->update([
                'status' => $data['status'],
            ]);
        });

        return back()->with('success', 'Order status updated.');
    }

    public function reviewApproval(Request $request, Order $order, InventoryService $inventory): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'approval_comment' => ['nullable', 'string', 'max:1000', 'required_if:decision,reject'],
        ]);

        DB::transaction(function () use ($data, $order, $inventory, $request): void {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->approval_status !== 'pending') {
                throw ValidationException::withMessages([
                    'decision' => 'This order has already been reviewed.',
                ]);
            }

            if ($data['decision'] === 'approve') {
                if ($lockedOrder->status === 'cancelled') {
                    throw ValidationException::withMessages([
                        'decision' => 'A cancelled order cannot be approved.',
                    ]);
                }

                $lockedOrder->update([
                    'approval_status' => 'approved',
                    'approval_comment' => $data['approval_comment'] ?? null,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'status' => $lockedOrder->source === 'pos' ? 'completed' : 'processing',
                ]);

                return;
            }

            if ($lockedOrder->status !== 'cancelled') {
                $this->restoreCancelledOrder($lockedOrder, $inventory, $request->user());
            }

            $lockedOrder->update([
                'approval_status' => 'rejected',
                'approval_comment' => $data['approval_comment'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'status' => 'cancelled',
            ]);
        });

        return back()->with('success', $data['decision'] === 'approve'
            ? 'Order approved.'
            : 'Order rejected. Reserved stock was returned and any payment was issued as outlet credit.');
    }

    private function restoreCancelledOrder(Order $order, InventoryService $inventory, User $user): void
    {
        foreach ($order->items()->with('salesReturnItems')->get() as $item) {
            $returnedBaseQuantity = (float) $item->salesReturnItems->sum('qty_base');
            $remainingBaseQuantity = round((float) $item->qty_base - $returnedBaseQuantity, 3);

            if ($remainingBaseQuantity <= 0) {
                continue;
            }

            $inventory->changeStock(
                (int) $order->branch_id,
                (int) $item->variant_id,
                $remainingBaseQuantity,
                'order_cancelled',
                'order',
                (int) $order->id,
                $user->id,
            );
        }

        $previousReturnCredit = (float) $order->salesReturns()->sum('customer_credit_amount');
        $cancellationCredit = round(max(0, (float) $order->paid_amount - $previousReturnCredit), 2);

        if ($cancellationCredit <= 0) {
            return;
        }

        if (! $order->customer_id) {
            throw ValidationException::withMessages([
                'status' => 'This paid order has no outlet account for its cancellation credit.',
            ]);
        }

        $customer = Customer::query()->lockForUpdate()->findOrFail($order->customer_id);
        $customer->update([
            'credit_balance' => round((float) $customer->credit_balance + $cancellationCredit, 2),
        ]);

        CustomerCreditTransaction::query()->create([
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'created_by' => $user->id,
            'type' => 'issued',
            'amount' => $cancellationCredit,
            'notes' => ($order->approval_status === 'pending' ? 'Rejection credit for ' : 'Cancellation credit for ').$order->order_number,
        ]);
    }

    private function authorizeOrderAccess(Request $request, Order $order): void
    {
        $user = $request->user();

        abort_if(! $user->isAdmin() && ! $user->customers()->exists(), 403);
        abort_unless($user->isAdmin() || $user->customers()->whereKey($order->customer_id)->exists(), 404);
    }
}
