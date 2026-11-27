<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\SalesReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SalesReturnController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if(! $user->isAdmin() && ! $user->customers()->exists(), 403);

        $filters = $request->validate([
            'invoice' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $orders = Order::query()
            ->whereNotNull('customer_id')
            ->where('approval_status', 'approved')
            ->where('status', '!=', 'cancelled')
            ->whereHas('customer', fn ($query) => $query->whereIn('customer_type', ['restaurant', 'shop']))
            ->when(! $user->isAdmin(), fn ($query) => $query->whereIn('customer_id', $user->customers()->select('customers.id')))
            ->when($filters['invoice'] ?? null, fn ($query, $invoice) => $query->where('order_number', 'like', '%'.$invoice.'%'))
            ->when($filters['phone'] ?? null, fn ($query, $phone) => $query->where(function ($query) use ($phone): void {
                $query->where('contact_phone', 'like', '%'.$phone.'%')
                    ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('phone', 'like', '%'.$phone.'%'));
            }))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->with(['customer', 'branch'])
            ->withCount('items')
            ->withSum('salesReturns', 'total_amount')
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.returns.index', [
            'orders' => $orders,
            'filters' => $filters,
        ]);
    }

    public function create(Request $request, Order $order): View
    {
        $this->authorizeOrderAccess($request, $order);
        $order->load(['customer', 'branch', 'items.unit', 'items.salesReturnItems']);

        abort_unless(in_array($order->customer?->customer_type, ['restaurant', 'shop'], true), 404);
        abort_unless($order->approval_status === 'approved', 404);
        abort_if($order->status === 'cancelled', 404);

        foreach ($order->items as $item) {
            $item->setAttribute(
                'return_unit_price',
                round(
                    (float) $item->unit_price * ((float) $order->subtotal > 0 ? (float) $order->total / (float) $order->subtotal : 0),
                    2,
                ),
            );
            $item->setAttribute(
                'returnable_quantity',
                max(0, round((float) $item->quantity - (float) $item->salesReturnItems->sum('quantity'), 3)),
            );
        }

        return view('admin.returns.create', ['order' => $order]);
    }

    public function store(Request $request, Order $order, SalesReturnService $returns): RedirectResponse
    {
        $this->authorizeOrderAccess($request, $order);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'numeric', 'min:0', 'decimal:0,3'],
        ]);

        $salesReturn = $returns->process($order, $data['items'], $data['reason'], $request->user());

        return redirect()
            ->route('admin.returns.index', ['invoice' => $order->order_number])
            ->with('success', 'Return '.$salesReturn->return_number.' recorded. Stock and the outlet balance were updated.');
    }

    private function authorizeOrderAccess(Request $request, Order $order): void
    {
        $user = $request->user();

        abort_if(! $user->isAdmin() && ! $user->customers()->exists(), 403);
        abort_unless($user->isAdmin() || $user->customers()->whereKey($order->customer_id)->exists(), 404);
    }
}
