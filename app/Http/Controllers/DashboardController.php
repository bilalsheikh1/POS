<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $todaySales = Order::query()
            ->whereDate('created_at', today())
            ->where('approval_status', 'approved')
            ->where('payment_status', 'paid')
            ->sum(DB::raw('total - returned_amount'));

        return view('admin.dashboard', [
            'todaySales' => $todaySales,
            'todayOrders' => Order::query()->whereDate('created_at', today())->count(),
            'pendingOrders' => Order::query()->where('approval_status', 'pending')->count(),
            'activeProducts' => Product::query()->where('is_active', true)->count(),
            'lowStock' => BranchStock::query()->where('qty_base', '<=', 5)->count(),
            'branchCount' => Branch::query()->where('is_active', true)->count(),
            'recentOrders' => Order::query()->with(['customer', 'branch'])->latest()->limit(8)->get(),
            'salesByDay' => Order::query()
                ->where('approval_status', 'approved')
                ->where('payment_status', 'paid')
                ->where('created_at', '>=', now()->subDays(6)->startOfDay())
                ->selectRaw('DATE(created_at) as date, SUM(total) as total')
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderBy('date')
                ->get()
                ->keyBy('date'),
        ]);
    }
}
