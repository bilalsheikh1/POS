<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderPlacementService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(): View
    {
        return view('storefront.home', [
            'categories' => $this->storeCategories(),
        ]);
    }

    public function shop(Request $request): View
    {
        return view('storefront.index', $this->shopData($request));
    }

    public function category(Request $request, Category $category): View
    {
        abort_unless($category->products()->where('is_active', true)->exists(), 404);

        return view('storefront.index', $this->shopData($request, $category));
    }

    public function categories(): View
    {
        return view('storefront.categories', [
            'categories' => $this->storeCategories(),
        ]);
    }

    public function offers(Request $request): View
    {
        $shopData = $this->shopData($request);

        return view('storefront.offers', [
            'branch' => $shopData['branch'],
            'branches' => $shopData['branches'],
            'categories' => $shopData['categories'],
            'offers' => $shopData['offers'],
        ]);
    }

    public function cart(): View
    {
        return view('storefront.cart', [
            'categories' => $this->storeCategories(),
        ]);
    }

    public function setBranch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'page' => ['required', Rule::in(['shop', 'category', 'offers'])],
            'category' => ['required_if:page,category', 'nullable', 'string', 'exists:categories,slug'],
        ]);
        $request->session()->put('store_branch_id', (int) $data['branch_id']);

        return match ($data['page']) {
            'category' => redirect()->route('storefront.category', ['category' => $data['category']]),
            'offers' => redirect()->route('storefront.offers'),
            default => redirect()->route('storefront.shop'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function shopData(Request $request, ?Category $selectedCategory = null): array
    {
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        $branch = $branches->firstWhere('id', $request->session()->get('store_branch_id')) ?? $branches->first();
        $categories = $this->storeCategories();
        $products = Product::query()
            ->where('is_active', true)
            ->when($selectedCategory, fn ($query) => $query->where('category_id', $selectedCategory->id))
            ->with([
                'category',
                'variants.unitOptions.unit',
                'variants.stockRecords' => fn ($query) => $query->where('branch_id', $branch?->id),
            ])
            ->orderBy('name')
            ->get();
        $offers = $products->flatMap(fn ($product) => $product->variants->flatMap(function ($variant) use ($product) {
            $stock = (float) ($variant->stockRecords->first()?->qty_base ?? 0);

            if ($stock <= 0) {
                return collect();
            }

            return $variant->unitOptions
                ->filter(function ($unitOption) use ($variant) {
                    $regularPrice = (float) $variant->default_price * (float) $unitOption->factor_to_base;

                    return $unitOption->price !== null && (float) $unitOption->price < $regularPrice;
                })
                ->map(function ($unitOption) use ($product, $variant, $stock) {
                    $regularPrice = round((float) $variant->default_price * (float) $unitOption->factor_to_base, 2);

                    return [
                        'product_name' => $product->name,
                        'variant_name' => $variant->name,
                        'variant_id' => $variant->id,
                        'unit_id' => $unitOption->unit_id,
                        'unit_name' => $unitOption->unit->short_name,
                        'factor' => (float) $unitOption->factor_to_base,
                        'stock' => $stock,
                        'sale_price' => (float) $unitOption->price,
                        'regular_price' => $regularPrice,
                        'savings' => round($regularPrice - (float) $unitOption->price, 2),
                    ];
                });
        }))->values();

        return [
            'branch' => $branch,
            'branches' => $branches,
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
            'products' => $products,
            'offers' => $offers,
        ];
    }

    public function checkout(Request $request): View
    {
        $customers = Customer::query()
            ->where('is_active', true)
            ->whereIn('customer_type', ['restaurant', 'shop'])
            ->with('prices')
            ->orderBy('name')
            ->get();
        $selectedCustomer = $customers->firstWhere('id', $request->session()->get('store_customer_id')) ?? $customers->first();

        return view('storefront.checkout', [
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->get(),
            'customers' => $customers,
            'selectedCustomer' => $selectedCustomer,
            'outletPrices' => $selectedCustomer?->prices->mapWithKeys(fn (CustomerPrice $price): array => [
                $price->variant_id.':'.$price->unit_id => (float) $price->rate,
            ]) ?? collect(),
            'categories' => $this->storeCategories(),
        ]);
    }

    public function setStoreCustomer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->whereIn('customer_type', ['restaurant', 'shop'])),
            ],
        ]);
        $request->session()->put('store_customer_id', (int) $data['customer_id']);

        return redirect()->route('storefront.checkout');
    }

    public function placeOrder(Request $request, OrderPlacementService $orders): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->whereIn('customer_type', ['restaurant', 'shop'])),
            ],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:variants,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);

        $branch = Branch::query()
            ->whereKey($data['branch_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $customer = Customer::query()->findOrFail($data['customer_id']);
        $data['payment_method'] = 'credit';
        $order = $orders->place($data, $branch, $customer, null, 'online');

        $request->session()->put('last_order_id', $order->id);

        return redirect()->route('storefront.confirmation');
    }

    public function confirmation(Request $request): View|RedirectResponse
    {
        $orderId = $request->session()->pull('last_order_id');

        if (! $orderId) {
            return redirect()->route('storefront.index');
        }

        return view('storefront.confirmation', [
            'order' => Order::query()->with(['items', 'branch', 'customer'])->findOrFail($orderId),
            'categories' => $this->storeCategories(),
        ]);
    }

    private function storeCategories(): Collection
    {
        return Category::query()
            ->whereHas('products', fn ($query) => $query->where('is_active', true))
            ->withCount(['products as active_products_count' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->get();
    }
}
