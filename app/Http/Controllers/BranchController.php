<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Variant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(): View
    {
        return view('admin.branches', [
            'branches' => Branch::query()
                ->withCount('stocks')
                ->withSum('stocks', 'qty_base')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:24', 'alpha_dash', 'unique:branches,code'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data): void {
            $branch = Branch::query()->create([
                'name' => $data['name'],
                'code' => strtoupper($data['code']),
                'address' => $data['address'] ?? null,
                'is_active' => true,
            ]);

            Variant::query()->each(function (Variant $variant) use ($branch): void {
                BranchStock::query()->create([
                    'branch_id' => $branch->id,
                    'variant_id' => $variant->id,
                    'qty_base' => 0,
                ]);
            });
        });

        return redirect()->route('admin.branches.index')->with('success', 'Branch added. Transfer stock to make products available there.');
    }
}
