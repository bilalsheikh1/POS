<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCreditTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesReturnService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array<string, int|float|string>  $quantities
     */
    public function process(Order $order, array $quantities, string $reason, User $user): SalesReturn
    {
        return DB::transaction(function () use ($order, $quantities, $reason, $user): SalesReturn {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->approval_status !== 'approved'
                || $lockedOrder->status === 'cancelled'
                || ! $lockedOrder->customer_id) {
                throw ValidationException::withMessages([
                    'Only approved active orders with an outlet account can be returned.',
                ]);
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($lockedOrder->customer_id);

            if (! in_array($customer->customer_type, ['restaurant', 'shop'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Returns are only available for restaurant and shop orders.',
                ]);
            }

            $items = [];
            $subtotalRatio = (float) $lockedOrder->subtotal > 0
                ? (float) $lockedOrder->total / (float) $lockedOrder->subtotal
                : 0;
            $totalAmount = 0.0;

            foreach ($quantities as $orderItemId => $requestedQuantity) {
                $quantity = (float) $requestedQuantity;

                if ($quantity <= 0) {
                    continue;
                }

                $item = OrderItem::query()
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->findOrFail((int) $orderItemId);
                $alreadyReturned = (float) SalesReturnItem::query()
                    ->where('order_item_id', $item->id)
                    ->sum('quantity');
                $remainingQuantity = (float) $item->quantity - $alreadyReturned;

                if ($quantity > $remainingQuantity + 0.0005) {
                    throw ValidationException::withMessages([
                        'items.'.$orderItemId => 'Return quantity cannot exceed the remaining quantity on this invoice.',
                    ]);
                }

                $unitPrice = round((float) $item->unit_price * $subtotalRatio, 2);
                $lineTotal = round($quantity * $unitPrice, 2);
                $baseQuantity = round($quantity * (float) $item->factor_to_base, 3);

                $items[] = [
                    'order_item' => $item,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'qty_base' => $baseQuantity,
                ];
                $totalAmount += $lineTotal;
            }

            $totalAmount = round($totalAmount, 2);

            if ($items === []) {
                throw ValidationException::withMessages([
                    'items' => 'Enter a return quantity greater than zero.',
                ]);
            }

            $invoiceAdjustment = min($totalAmount, $lockedOrder->balance_due);
            $customerCredit = round(max(0, $totalAmount - $invoiceAdjustment), 2);
            $salesReturn = SalesReturn::query()->create([
                'return_number' => 'PENDING-'.Str::uuid(),
                'order_id' => $lockedOrder->id,
                'customer_id' => $customer->id,
                'branch_id' => $lockedOrder->branch_id,
                'processed_by' => $user->id,
                'total_amount' => $totalAmount,
                'invoice_adjustment' => $invoiceAdjustment,
                'customer_credit_amount' => $customerCredit,
                'reason' => $reason,
            ]);

            foreach ($items as $line) {
                /** @var OrderItem $orderItem */
                $orderItem = $line['order_item'];
                SalesReturnItem::query()->create([
                    'sales_return_id' => $salesReturn->id,
                    'order_item_id' => $orderItem->id,
                    'variant_id' => $orderItem->variant_id,
                    'unit_id' => $orderItem->unit_id,
                    'quantity' => $line['quantity'],
                    'qty_base' => $line['qty_base'],
                    'unit_price' => $line['unit_price'],
                    'unit_cost_base' => $orderItem->unit_cost_base,
                    'cost_is_estimated' => $orderItem->cost_is_estimated,
                    'line_total' => $line['line_total'],
                ]);

                $this->inventory->changeStock(
                    (int) $lockedOrder->branch_id,
                    (int) $orderItem->variant_id,
                    (float) $line['qty_base'],
                    'sales_return',
                    'sales_return',
                    (int) $salesReturn->id,
                    $user->id,
                );
            }

            $salesReturn->update([
                'return_number' => 'RET-'.now()->format('Ymd').'-'.str_pad((string) $salesReturn->id, 6, '0', STR_PAD_LEFT),
            ]);

            $returnedAmount = round((float) $lockedOrder->returned_amount + $totalAmount, 2);
            $newBalanceDue = max(0, round((float) $lockedOrder->total - (float) $lockedOrder->paid_amount - $returnedAmount, 2));
            $lockedOrder->update([
                'returned_amount' => $returnedAmount,
                'payment_status' => $newBalanceDue <= 0
                    ? 'paid'
                    : ((float) $lockedOrder->paid_amount > 0 || $returnedAmount > 0 ? 'partial' : 'unpaid'),
            ]);

            if ($customerCredit > 0) {
                $customer->update([
                    'credit_balance' => round((float) $customer->credit_balance + $customerCredit, 2),
                ]);

                CustomerCreditTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'sales_return_id' => $salesReturn->id,
                    'created_by' => $user->id,
                    'type' => 'issued',
                    'amount' => $customerCredit,
                    'notes' => 'Return credit from '.$lockedOrder->order_number,
                ]);
            }

            return $salesReturn->load(['items.orderItem', 'customer', 'order']);
        });
    }
}
