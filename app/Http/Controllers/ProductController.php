<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReceiptItem;
use App\Models\StockTransferItem;
use App\Models\Unit;
use App\Models\Variant;
use App\Models\VariantUnit;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('admin.products', [
            'categories' => Category::query()->orderBy('name')->get(),
            'units' => Unit::query()->orderBy('name')->get(),
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()
                ->with(['category', 'variants.baseUnit', 'variants.stockRecords.branch'])
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'measurement_title' => ['nullable', 'string', 'max:80'],
            'sku' => ['required', 'string', 'max:80', 'unique:variants,sku'],
            'variant_name' => ['required', 'string', 'max:120'],
            'base_unit_id' => ['required', 'exists:units,id'],
            'default_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'branch_id' => ['required', 'exists:branches,id'],
            'opening_stock' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,3'],
        ]);

        DB::transaction(function () use ($data, $inventory, $request): void {
            $product = Product::query()->create([
                'category_id' => $data['category_id'],
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(6)),
                'measurement_title' => $data['measurement_title'] ?? null,
                'is_active' => true,
            ]);

            $variant = Variant::query()->create([
                'product_id' => $product->id,
                'base_unit_id' => $data['base_unit_id'],
                'name' => $data['variant_name'],
                'sku' => $data['sku'],
                'default_price' => $data['default_price'],
                'cost_price' => $data['cost_price'],
            ]);

            VariantUnit::query()->create([
                'variant_id' => $variant->id,
                'unit_id' => $data['base_unit_id'],
                'factor_to_base' => 1,
            ]);

            BranchStock::query()->create([
                'branch_id' => $data['branch_id'],
                'variant_id' => $variant->id,
                'qty_base' => 0,
            ]);

            if ((float) $data['opening_stock'] > 0) {
                $inventory->changeStock(
                    (int) $data['branch_id'],
                    (int) $variant->id,
                    (float) $data['opening_stock'],
                    'opening',
                    'opening',
                    null,
                    $request->user()->id,
                );
            }
        });

        return redirect()->route('admin.products.index')->with('success', 'Product and opening stock saved.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:160'],
            'measurement_title' => ['nullable', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
        ]);

        $product->update($data);

        return redirect()->route('admin.products.index')->with('success', 'Product details updated.');
    }

    public function updateVariant(Request $request, Product $product, Variant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['required', 'string', 'max:80', Rule::unique('variants', 'sku')->ignore($variant->id)],
            'default_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $variant->update($data);

        return redirect()->route('admin.products.index')->with('success', 'Variant details and prices updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        DB::transaction(function () use ($product): void {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($this->hasInventoryOrSalesHistory($lockedProduct)) {
                throw ValidationException::withMessages([
                    'product' => 'This product has stock or transaction history and cannot be permanently deleted. Set it to inactive instead.',
                ]);
            }

            $lockedProduct->delete();
        });

        return redirect()->route('admin.products.index')->with('success', 'Product deleted.');
    }

    private function hasInventoryOrSalesHistory(Product $product): bool
    {
        $variantIds = $product->variants()->pluck('id');

        if ($variantIds->isEmpty()) {
            return false;
        }

        if (OrderItem::query()->whereIn('variant_id', $variantIds)->exists()
            || StockMovement::query()->whereIn('variant_id', $variantIds)->exists()
            || StockReceiptItem::query()->whereIn('variant_id', $variantIds)->exists()
            || StockTransferItem::query()->whereIn('variant_id', $variantIds)->exists()) {
            return true;
        }

        return DB::table('branch_stocks')
            ->whereIn('variant_id', $variantIds)
            ->where('qty_base', '!=', 0)
            ->exists();
    }
}
