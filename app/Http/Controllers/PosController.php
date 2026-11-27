<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Services\OrderPlacementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        $branch = $branches->firstWhere('id', $request->integer('branch_id')) ?? $branches->first();

        abort_if(! $branch, 404, 'Create an active branch before opening the POS.');

        $customers = $user->isAdmin()
            ? Customer::query()
                ->where('is_active', true)
                ->whereIn('customer_type', ['restaurant', 'shop'])
                ->orderBy('name')
                ->get()
            : $user->customers()
                ->where('customers.is_active', true)
                ->whereIn('customers.customer_type', ['restaurant', 'shop'])
                ->orderBy('customers.name')
                ->get();
        $selectedCustomer = $customers->firstWhere('id', $request->integer('customer_id')) ?? $customers->first();

        abort_if($customers->isEmpty(), 403, 'Assign at least one active restaurant or shop to this account before opening the POS.');

        $productQuery = Product::query()
            ->where('is_active', true)
            ->with([
                'category',
                'variants.baseUnit',
                'variants.unitOptions.unit',
                'variants.stockRecords' => fn ($query) => $query->where('branch_id', $branch->id),
                'variants.customerPrices' => fn ($query) => $query->where('customer_id', $selectedCustomer?->id ?? 0),
            ])
            ->orderBy('name');

        $products = $productQuery->get();

        return view('admin.pos', [
            'branch' => $branch,
            'branches' => $branches,
            'categories' => $products->pluck('category')->unique('id')->values(),
            'products' => $products,
            'customers' => $customers,
            'selectedCustomer' => $selectedCustomer,
        ]);
    }

    public function store(Request $request, OrderPlacementService $orders): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'payment_method' => ['required', 'in:cash,card,bank_transfer,credit'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:variants,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);

        $branch = Branch::query()
            ->whereKey($data['branch_id'])
            ->where('is_active', true)
            ->firstOrFail();
        $customerQuery = Customer::query()
            ->where('is_active', true)
            ->whereIn('customer_type', ['restaurant', 'shop']);

        if (! $request->user()->isAdmin()) {
            $customer = $request->user()->customers()
                ->where('is_active', true)
                ->whereIn('customer_type', ['restaurant', 'shop'])
                ->whereKey($data['customer_id'])
                ->firstOrFail();
        } else {
            $customer = $customerQuery->findOrFail($data['customer_id']);
        }

        $order = $orders->place($data, $branch, $customer, $request->user(), 'pos');

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('success', $order->approval_status === 'pending'
                ? 'Sale submitted for admin approval. Inventory is reserved until the order is reviewed.'
                : ($data['payment_method'] === 'credit'
                    ? 'Credit sale recorded and inventory updated.'
                    : 'Sale completed and inventory updated.'));
    }
}
