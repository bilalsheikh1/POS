<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\StockReceiptItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Variant;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        $branch = $branches->firstWhere('id', $request->integer('branch_id')) ?? $branches->first();

        return view('admin.inventory', [
            'branches' => $branches,
            'branch' => $branch,
            'stocks' => $branch
                ? BranchStock::query()
                    ->where('branch_id', $branch->id)
                    ->with(['variant.product', 'variant.baseUnit'])
                    ->orderBy('id')
                    ->get()
                : collect(),
            'variants' => Variant::query()->with('product')->orderBy('id')->get(),
            'transfers' => StockTransfer::query()
                ->with(['fromBranch', 'toBranch', 'items.variant.product'])
                ->latest()
                ->limit(10)
                ->get(),
            'receipts' => StockReceipt::query()
                ->with(['branch', 'items'])
                ->latest('received_at')
                ->limit(10)
                ->get(),
            'movements' => StockMovement::query()
                ->with(['branch', 'variant.product', 'variant.baseUnit', 'createdBy'])
                ->latest()
                ->limit(25)
                ->get(),
        ]);
    }

    public function receive(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'supplier_name' => ['required', 'string', 'max:120'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['required', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', 'exists:variants,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $branch = Branch::query()
            ->whereKey($data['branch_id'])
            ->where('is_active', true)
            ->firstOrFail();

        DB::transaction(function () use ($data, $branch, $inventory, $request): void {
            $receipt = StockReceipt::query()->create([
                'receipt_number' => 'PENDING-'.Str::uuid(),
                'supplier_name' => $data['supplier_name'],
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'branch_id' => $branch->id,
                'created_by' => $request->user()->id,
                'total_cost' => 0,
                'notes' => $data['notes'] ?? null,
                'received_at' => now(),
            ]);

            $totalCost = 0.0;

            foreach ($data['items'] as $item) {
                $variant = Variant::query()
                    ->with(['product', 'baseUnit'])
                    ->whereHas('product', fn ($query) => $query->where('is_active', true))
                    ->findOrFail((int) $item['variant_id']);
                $quantity = (float) $item['quantity'];
                $unitCost = (float) $item['unit_cost'];
                $lineTotal = round($quantity * $unitCost, 2);
                $variant->update(['cost_price' => $unitCost]);

                StockReceiptItem::query()->create([
                    'stock_receipt_id' => $receipt->id,
                    'variant_id' => $variant->id,
                    'unit_id' => $variant->base_unit_id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'sku' => $variant->sku,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                ]);

                $inventory->changeStock(
                    (int) $branch->id,
                    (int) $variant->id,
                    $quantity,
                    'purchase_received',
                    'stock_receipt',
                    (int) $receipt->id,
                    $request->user()->id,
                );

                $totalCost += $lineTotal;
            }

            $receipt->update([
                'receipt_number' => 'RCV-'.now()->format('Ymd').'-'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT),
                'total_cost' => round($totalCost, 2),
            ]);
        });

        return back()->with('success', 'Supplier delivery received and stock levels updated.');
    }

    public function adjust(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'variant_id' => ['required', 'exists:variants,id'],
            'quantity_change' => ['required', 'numeric', 'not_in:0', 'decimal:0,3'],
        ]);

        DB::transaction(function () use ($data, $inventory, $request): void {
            $inventory->changeStock(
                (int) $data['branch_id'],
                (int) $data['variant_id'],
                (float) $data['quantity_change'],
                'adjustment',
                'adjustment',
                null,
                $request->user()->id,
            );
        });

        return back()->with('success', 'Inventory adjustment recorded.');
    }

    public function transfer(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'from_branch_id' => ['required', 'exists:branches,id', 'different:to_branch_id'],
            'to_branch_id' => ['required', 'exists:branches,id'],
            'variant_id' => ['required', 'exists:variants,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);

        DB::transaction(function () use ($data, $inventory, $request): void {
            $transfer = StockTransfer::query()->create([
                'transfer_number' => 'PENDING-'.Str::uuid(),
                'from_branch_id' => $data['from_branch_id'],
                'to_branch_id' => $data['to_branch_id'],
                'created_by' => $request->user()->id,
                'status' => 'completed',
            ]);
            $transfer->update([
                'transfer_number' => 'TRF-'.now()->format('Ymd').'-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT),
            ]);

            $quantity = (float) $data['quantity'];
            StockTransferItem::query()->create([
                'stock_transfer_id' => $transfer->id,
                'variant_id' => $data['variant_id'],
                'qty_base' => $quantity,
            ]);

            $inventory->changeStock(
                (int) $data['from_branch_id'],
                (int) $data['variant_id'],
                -$quantity,
                'transfer_out',
                'transfer',
                (int) $transfer->id,
                $request->user()->id,
            );
            $inventory->changeStock(
                (int) $data['to_branch_id'],
                (int) $data['variant_id'],
                $quantity,
                'transfer_in',
                'transfer',
                (int) $transfer->id,
                $request->user()->id,
            );
        });

        return back()->with('success', 'Stock transferred between branches.');
    }
}
