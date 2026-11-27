<?php

namespace App\Services;

use App\Models\BranchStock;
use App\Models\StockMovement;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function changeStock(
        int $branchId,
        int $variantId,
        float $quantityChange,
        string $type,
        ?string $referenceType,
        ?int $referenceId,
        ?int $userId,
    ): void {
        $stock = BranchStock::query()->firstOrCreate(
            ['branch_id' => $branchId, 'variant_id' => $variantId],
            ['qty_base' => 0],
        );
        $stock = BranchStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
        $newQuantity = (float) $stock->qty_base + $quantityChange;

        if ($newQuantity < -0.0005) {
            throw ValidationException::withMessages([
                'quantity_change' => 'There is not enough stock to complete this transaction.',
                'quantity' => 'There is not enough stock to complete this transaction.',
                'items' => 'There is not enough stock to complete this transaction.',
            ]);
        }

        $stock->update(['qty_base' => max(0, $newQuantity)]);

        StockMovement::query()->create([
            'branch_id' => $branchId,
            'variant_id' => $variantId,
            'created_by' => $userId,
            'qty_base' => $quantityChange,
            'type' => $type,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
        ]);
    }
}
