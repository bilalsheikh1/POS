<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerCreditTransaction;
use App\Models\CustomerPrice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderPlacementService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param array{
     *     items: array<int, array{variant_id: int, unit_id: int, quantity: int|float|string}>,
     *     discount?: int|float|string,
     *     payment_method?: string,
     *     notes?: ?string,
     *     name?: string,
     *     phone?: string,
     *     email?: ?string,
     *     address?: string
     * } $data
     */
    public function place(
        array $data,
        Branch $branch,
        ?Customer $customer,
        ?User $user,
        string $source,
    ): Order {
        return DB::transaction(function () use ($data, $branch, $customer, $user, $source): Order {
            $isPos = $source === 'pos';
            $isAdminOrder = $user?->isAdmin() ?? false;
            $paymentMethod = $data['payment_method'] ?? ($isPos ? null : 'credit');
            $customer = $customer
                ? Customer::query()->lockForUpdate()->findOrFail($customer->id)
                : null;

            if (! $customer || ! in_array($customer->customer_type, ['restaurant', 'shop'], true) || ! $customer->is_active) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Every sale must belong to an active restaurant or shop account.',
                ]);
            }

            $order = Order::query()->create([
                'order_number' => 'PENDING-'.Str::uuid(),
                'source' => $source,
                'status' => $isPos && $isAdminOrder ? 'completed' : 'pending',
                'approval_status' => $isAdminOrder ? 'approved' : 'pending',
                'reviewed_by' => null,
                'reviewed_at' => null,
                'payment_status' => 'pending',
                'payment_method' => $paymentMethod,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'created_by' => $user?->id,
                'subtotal' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 0,
                'paid_amount' => 0,
                'returned_amount' => 0,
                'contact_name' => $data['name'] ?? null,
                'contact_phone' => $data['phone'] ?? null,
                'contact_email' => $data['email'] ?? null,
                'delivery_address' => $data['address'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = 0.0;

            foreach ($data['items'] as $item) {
                $variant = Variant::query()
                    ->with(['product', 'unitOptions.unit'])
                    ->findOrFail((int) $item['variant_id']);

                if (! $variant->product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the selected products is no longer available.',
                    ]);
                }

                $unitOption = $variant->unitOptions->firstWhere('unit_id', (int) $item['unit_id']);

                if (! $unitOption) {
                    throw ValidationException::withMessages([
                        'items' => 'The selected selling unit is not available for this product.',
                    ]);
                }

                $quantity = (float) $item['quantity'];
                $factor = (float) $unitOption->factor_to_base;
                $customerPrice = $customer
                    ? CustomerPrice::query()
                        ->where('customer_id', $customer->id)
                        ->where('variant_id', $variant->id)
                        ->where('unit_id', $unitOption->unit_id)
                        ->value('rate')
                    : null;
                $unitPrice = (float) ($customerPrice ?? $unitOption->price ?? ((float) $variant->default_price * $factor));
                $lineTotal = round($quantity * $unitPrice, 2);
                $baseQuantity = round($quantity * $factor, 3);

                $this->inventory->changeStock(
                    (int) $branch->id,
                    (int) $variant->id,
                    -$baseQuantity,
                    $isPos ? 'pos_sale' : 'online_sale',
                    'order',
                    (int) $order->id,
                    $user?->id,
                );

                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'variant_id' => $variant->id,
                    'unit_id' => $unitOption->unit_id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'unit_name' => $unitOption->unit->short_name,
                    'quantity' => $quantity,
                    'factor_to_base' => $factor,
                    'qty_base' => $baseQuantity,
                    'unit_price' => $unitPrice,
                    'unit_cost_base' => $variant->cost_price,
                    'cost_is_estimated' => false,
                    'line_total' => $lineTotal,
                ]);

                $subtotal += $lineTotal;
            }

            $discount = round((float) ($data['discount'] ?? 0), 2);

            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => 'Discount cannot exceed the order subtotal.',
                ]);
            }

            $total = round($subtotal - $discount, 2);
            $isCreditSale = $paymentMethod === 'credit';
            $creditApplied = $isPos ? round(min((float) $customer->credit_balance, $total), 2) : 0;
            $remainingTotal = round(max(0, $total - $creditApplied), 2);

            if ($isCreditSale) {
                $outstanding = (float) $customer->orders()
                    ->where('payment_method', 'credit')
                    ->where('status', '!=', 'cancelled')
                    ->whereIn('payment_status', ['unpaid', 'partial'])
                    ->sum(DB::raw('total - paid_amount - returned_amount'));

                if ((float) $customer->credit_limit <= 0 || $outstanding + $remainingTotal > (float) $customer->credit_limit) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'This sale exceeds the account credit limit. Collect a payment or increase the limit first.',
                    ]);
                }
            }

            $paidAmount = $creditApplied + ($isPos && ! $isCreditSale ? $remainingTotal : 0);
            $paymentStatus = $paidAmount >= $total
                ? 'paid'
                : ($paidAmount > 0 ? 'partial' : ($isCreditSale ? 'unpaid' : 'pending'));

            $order->update([
                'order_number' => strtoupper($source).'-'.now()->format('Ymd').'-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
                'subtotal' => round($subtotal, 2),
                'discount' => $discount,
                'total' => $total,
                'paid_amount' => $paidAmount,
                'payment_status' => $paymentStatus,
            ]);

            if ($creditApplied > 0) {
                OrderPayment::query()->create([
                    'order_id' => $order->id,
                    'received_by' => $user?->id,
                    'amount' => $creditApplied,
                    'method' => 'store_credit',
                    'notes' => 'Outlet credit from a previous return was applied.',
                    'received_at' => now(),
                ]);

                $customer->update([
                    'credit_balance' => round((float) $customer->credit_balance - $creditApplied, 2),
                ]);

                CustomerCreditTransaction::query()->create([
                    'customer_id' => $customer->id,
                    'order_id' => $order->id,
                    'created_by' => $user?->id,
                    'type' => 'applied',
                    'amount' => $creditApplied,
                    'notes' => 'Applied to '.$order->order_number,
                ]);
            }

            $collectedAmount = $isPos && ! $isCreditSale ? $remainingTotal : 0;

            if ($collectedAmount > 0) {
                OrderPayment::query()->create([
                    'order_id' => $order->id,
                    'received_by' => $user?->id,
                    'amount' => $collectedAmount,
                    'method' => (string) $paymentMethod,
                    'notes' => 'Payment collected at POS.',
                    'received_at' => now(),
                ]);
            }

            return $order->load(['items', 'branch', 'customer']);
        });
    }
}
