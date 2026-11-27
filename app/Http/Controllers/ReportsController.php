<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\BusinessExpense;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\SalesReturn;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->isAdmin();
        abort_if(! $isAdmin && ! $user->customers()->exists(), 403);

        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(function ($query) use ($user, $isAdmin): void {
                    $query->whereIn('customer_type', ['restaurant', 'shop']);

                    if (! $isAdmin) {
                        $query->whereIn('id', $user->customers()->select('customers.id'));
                    }
                }),
            ],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $endDate = $filters['end_date'] ?? now()->toDateString();
        $startDate = $filters['start_date'] ?? Carbon::parse($endDate)->startOfMonth()->toDateString();

        if ($endDate < $startDate) {
            throw ValidationException::withMessages([
                'end_date' => 'The end date must be on or after the start date.',
            ]);
        }

        $filters = [
            ...$filters,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_at' => Carbon::parse($startDate)->startOfDay(),
            'end_at' => Carbon::parse($endDate)->endOfDay(),
        ];

        $orders = $this->ordersInPeriod($user, $filters);
        $returns = $this->returnsInPeriod($user, $filters);
        $orderIds = (clone $orders)->select('orders.id');
        $returnIds = (clone $returns)->select('sales_returns.id');

        $grossSales = (float) (clone $orders)->sum('subtotal');
        $discounts = (float) (clone $orders)->sum('discount');
        $salesAfterDiscounts = (float) (clone $orders)->sum('total');
        $returnTotal = (float) (clone $returns)->sum('total_amount');
        $salesCost = $isAdmin
            ? (float) DB::table('order_items')
                ->whereIn('order_id', $orderIds)
                ->sum(DB::raw('qty_base * COALESCE(unit_cost_base, 0)'))
            : 0.0;
        $returnedCost = $isAdmin
            ? (float) DB::table('sales_return_items')
                ->whereIn('sales_return_id', $returnIds)
                ->sum(DB::raw('qty_base * COALESCE(unit_cost_base, 0)'))
            : 0.0;
        $estimatedCostLines = $isAdmin
            ? DB::table('order_items')
                ->whereIn('order_id', $orderIds)
                ->where('cost_is_estimated', true)
                ->count()
                + DB::table('sales_return_items')
                    ->whereIn('sales_return_id', $returnIds)
                    ->where('cost_is_estimated', true)
                    ->count()
            : 0;
        $missingCostLines = $isAdmin
            ? DB::table('order_items')
                ->whereIn('order_id', $orderIds)
                ->whereNull('unit_cost_base')
                ->count()
                + DB::table('sales_return_items')
                    ->whereIn('sales_return_id', $returnIds)
                    ->whereNull('unit_cost_base')
                    ->count()
            : 0;

        $netSales = round($salesAfterDiscounts - $returnTotal, 2);
        $netCost = round($salesCost - $returnedCost, 2);
        $grossProfit = round($netSales - $netCost, 2);

        $expenseQuery = BusinessExpense::query()
            ->whereBetween('expense_date', [$filters['start_at'], $filters['end_at']])
            ->when($filters['customer_id'] ?? null, fn ($query, $customerId) => $query->where('customer_id', $customerId))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('branch_id', $branchId));
        $expenseTotal = $isAdmin ? (float) (clone $expenseQuery)->sum('amount') : 0.0;

        $paymentTotal = OrderPayment::query()
            ->whereBetween('received_at', [$filters['start_at'], $filters['end_at']])
            ->where('method', '!=', 'store_credit')
            ->whereHas('order', fn (Builder $query) => $this->applyOrderFilters($query, $user, $filters))
            ->sum('amount');

        $outstanding = $this->applyOrderFilters(
            Order::query()->where('created_at', '<=', $filters['end_at']),
            $user,
            $filters,
        )
            ->whereRaw('total - paid_amount - returned_amount > 0')
            ->sum(DB::raw('total - paid_amount - returned_amount'));

        $salesByOutlet = (clone $orders)
            ->select('customer_id')
            ->selectRaw('COUNT(*) as order_count, SUM(subtotal) as gross_sales, SUM(discount) as discounts, SUM(total) as sales_after_discounts')
            ->with('customer:id,name')
            ->groupBy('customer_id')
            ->orderByDesc('gross_sales')
            ->get();
        $returnsByOutlet = (clone $returns)
            ->select('customer_id')
            ->selectRaw('SUM(total_amount) as return_total')
            ->with('customer:id,name')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');
        $salesByOutlet->each(function ($row) use ($returnsByOutlet): void {
            $row->setAttribute('return_total', (float) ($returnsByOutlet->get($row->customer_id)?->return_total ?? 0));
            $row->setAttribute(
                'net_sales',
                round((float) $row->sales_after_discounts - (float) $row->return_total, 2),
            );
        });
        $returnsByOutlet->each(function ($row) use ($salesByOutlet): void {
            if ($salesByOutlet->contains('customer_id', $row->customer_id)) {
                return;
            }

            $salesByOutlet->push((object) [
                'customer_id' => $row->customer_id,
                'order_count' => 0,
                'sales_after_discounts' => 0,
                'return_total' => (float) $row->return_total,
                'net_sales' => round(0 - (float) $row->return_total, 2),
                'customer' => $row->customer,
            ]);
        });
        $salesByOutlet = $salesByOutlet->sortByDesc('net_sales')->values();

        $salesByBranch = (clone $orders)
            ->select('branch_id')
            ->selectRaw('COUNT(*) as order_count, SUM(total) as sales_total')
            ->with('branch:id,name')
            ->groupBy('branch_id')
            ->orderByDesc('sales_total')
            ->get();
        $salesByEmployee = $isAdmin
            ? (clone $orders)
                ->whereNotNull('created_by')
                ->select('created_by')
                ->selectRaw('COUNT(*) as order_count, SUM(total) as sales_total')
                ->with('createdBy:id,name,employee_code')
                ->groupBy('created_by')
                ->orderByDesc('sales_total')
                ->get()
            : collect();

        $customers = Customer::query()
            ->whereIn('customer_type', ['restaurant', 'shop'])
            ->when(! $isAdmin, fn ($query) => $query->whereIn('id', $user->customers()->select('customers.id')))
            ->orderBy('name')
            ->get(['id', 'name', 'customer_type', 'is_active']);
        $branches = Branch::query()->orderBy('name')->get(['id', 'name', 'is_active']);
        $expenses = $isAdmin
            ? (clone $expenseQuery)
                ->with(['branch:id,name', 'customer:id,name', 'createdBy:id,name'])
                ->orderByDesc('expense_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
            : collect();

        $inventoryValue = $isAdmin
            ? (float) DB::table('branch_stocks')
                ->join('variants', 'variants.id', '=', 'branch_stocks.variant_id')
                ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('branch_stocks.branch_id', $branchId))
                ->sum(DB::raw('branch_stocks.qty_base * variants.cost_price'))
            : null;
        $lowStock = $isAdmin
            ? BranchStock::query()
                ->with(['branch:id,name', 'variant:id,product_id,name,base_unit_id', 'variant.baseUnit:id,short_name', 'variant.product:id,name'])
                ->where('qty_base', '<=', 5)
                ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('branch_id', $branchId))
                ->whereHas('variant.product', fn ($query) => $query->where('is_active', true))
                ->orderBy('qty_base')
                ->limit(8)
                ->get()
            : collect();

        return view('admin.reports', [
            'isAdmin' => $isAdmin,
            'filters' => $filters,
            'customers' => $customers,
            'branches' => $branches,
            'salesByOutlet' => $salesByOutlet,
            'salesByBranch' => $salesByBranch,
            'salesByEmployee' => $salesByEmployee,
            'expenses' => $expenses,
            'lowStock' => $lowStock,
            'inventoryValue' => $inventoryValue,
            'estimatedCostLines' => $estimatedCostLines,
            'missingCostLines' => $missingCostLines,
            'financials' => [
                'order_count' => (clone $orders)->count(),
                'pending_count' => (clone $orders)->whereIn('status', ['pending', 'processing'])->count(),
                'gross_sales' => round($grossSales, 2),
                'discounts' => round($discounts, 2),
                'sales_after_discounts' => round($salesAfterDiscounts, 2),
                'returns' => round($returnTotal, 2),
                'net_sales' => $netSales,
                'sales_cost' => round($salesCost, 2),
                'returned_cost' => round($returnedCost, 2),
                'net_cost' => $netCost,
                'gross_profit' => $grossProfit,
                'expenses' => round($expenseTotal, 2),
                'net_profit' => round($grossProfit - $expenseTotal, 2),
                'payments_received' => round((float) $paymentTotal, 2),
                'outstanding' => round((float) $outstanding, 2),
            ],
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $request->validate($this->expenseRules());
        BusinessExpense::query()->create($data + ['created_by' => $request->user()->id]);

        return redirect()
            ->route('admin.reports.index', $this->reportQueryParams($request))
            ->with('success', 'Operating expense recorded.');
    }

    public function updateExpense(Request $request, BusinessExpense $expense): RedirectResponse
    {
        $expense->update($request->validate($this->expenseRules()));

        return redirect()
            ->route('admin.reports.index', $this->reportQueryParams($request))
            ->with('success', 'Operating expense updated.');
    }

    public function destroyExpense(Request $request, BusinessExpense $expense): RedirectResponse
    {
        $expense->delete();

        return redirect()
            ->route('admin.reports.index', $this->reportQueryParams($request))
            ->with('success', 'Operating expense deleted.');
    }

    private function expenseRules(): array
    {
        return [
            'category' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(fn ($query) => $query->whereIn('customer_type', ['restaurant', 'shop'])),
            ],
        ];
    }

    private function ordersInPeriod(User $user, array $filters): Builder
    {
        return $this->applyOrderFilters(
            Order::query()->whereBetween('created_at', [$filters['start_at'], $filters['end_at']]),
            $user,
            $filters,
        );
    }

    private function returnsInPeriod(User $user, array $filters): Builder
    {
        return SalesReturn::query()
            ->whereBetween('created_at', [$filters['start_at'], $filters['end_at']])
            ->whereHas('order', fn ($query) => $query->where('approval_status', 'approved'))
            ->when($filters['customer_id'] ?? null, fn ($query, $customerId) => $query->where('customer_id', $customerId))
            ->when($filters['branch_id'] ?? null, fn ($query, $branchId) => $query->where('branch_id', $branchId))
            ->when(! $user->isAdmin(), fn ($query) => $query->whereIn('customer_id', $user->customers()->select('customers.id')));
    }

    private function applyOrderFilters(Builder $query, User $user, array $filters): Builder
    {
        return $query
            ->where('approval_status', 'approved')
            ->where('status', '!=', 'cancelled')
            ->when($filters['customer_id'] ?? null, fn ($builder, $customerId) => $builder->where('customer_id', $customerId))
            ->when($filters['branch_id'] ?? null, fn ($builder, $branchId) => $builder->where('branch_id', $branchId))
            ->when(! $user->isAdmin(), fn ($builder) => $builder->whereIn('customer_id', $user->customers()->select('customers.id')));
    }

    private function reportQueryParams(Request $request): array
    {
        return array_filter(
            [
                'start_date' => $request->input('report_start_date'),
                'end_date' => $request->input('report_end_date'),
                'customer_id' => $request->input('report_customer_id'),
                'branch_id' => $request->input('report_branch_id'),
            ],
            fn ($value) => $value !== null && $value !== '',
        );
    }
}
