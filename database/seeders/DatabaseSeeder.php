<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variant;
use App\Models\VariantUnit;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@snap.local'],
            ['name' => 'Snap Admin', 'password' => 'password', 'role' => 'admin', 'customer_id' => null],
        );
        Customer::query()->updateOrCreate(
            ['phone' => '+920000000001'],
            [
                'name' => 'Green Table Restaurant',
                'customer_type' => 'restaurant',
                'email' => 'orders@greentable.example',
                'address' => 'Main Market',
                'credit_limit' => 100000,
                'is_active' => true,
            ],
        );
        Customer::query()->updateOrCreate(
            ['phone' => '+920000000002'],
            [
                'name' => 'Corner Shop',
                'customer_type' => 'shop',
                'email' => 'orders@cornershop.example',
                'address' => 'City Centre',
                'credit_limit' => 50000,
                'is_active' => true,
            ],
        );
        $branch = Branch::query()->firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'Main Store', 'address' => 'Downtown', 'is_active' => true],
        );
        $units = collect([
            ['name' => 'Can', 'short_name' => 'can'],
            ['name' => 'Each', 'short_name' => 'ea'],
            ['name' => 'Box', 'short_name' => 'box'],
        ])->mapWithKeys(fn (array $unit): array => [
            $unit['short_name'] => Unit::query()->firstOrCreate(
                ['short_name' => $unit['short_name']],
                ['name' => $unit['name']],
            ),
        ]);

        $categories = collect([
            'Drinks' => 'drinks',
            'Snacks' => 'snacks',
            'Lifestyle' => 'lifestyle',
        ])->mapWithKeys(fn (string $slug, string $name): array => [
            $name => Category::query()->firstOrCreate(['slug' => $slug], ['name' => $name]),
        ]);

        $catalog = [
            [
                'category' => 'Drinks',
                'name' => 'Citrus Sparkling Water',
                'variant' => '330 ml can',
                'sku' => 'DRK-001',
                'unit' => 'can',
                'price' => 120,
                'cost' => 55,
                'stock' => 48,
                'box_price' => 2600,
            ],
            [
                'category' => 'Snacks',
                'name' => 'Dark Chocolate',
                'variant' => '70 g bar',
                'sku' => 'SNK-001',
                'unit' => 'ea',
                'price' => 350,
                'cost' => 190,
                'stock' => 32,
            ],
            [
                'category' => 'Lifestyle',
                'name' => 'Canvas Tote Bag',
                'variant' => 'Natural cotton',
                'sku' => 'LFS-001',
                'unit' => 'ea',
                'price' => 900,
                'cost' => 450,
                'stock' => 8,
            ],
        ];

        foreach ($catalog as $item) {
            $product = Product::query()->firstOrCreate(
                ['slug' => Str::slug($item['name'])],
                [
                    'category_id' => $categories[$item['category']]->id,
                    'name' => $item['name'],
                    'measurement_title' => $item['variant'],
                    'is_active' => true,
                ],
            );
            $variant = Variant::query()->firstOrCreate(
                ['sku' => $item['sku']],
                [
                    'product_id' => $product->id,
                    'base_unit_id' => $units[$item['unit']]->id,
                    'name' => $item['variant'],
                    'default_price' => $item['price'],
                    'cost_price' => $item['cost'],
                ],
            );
            VariantUnit::query()->firstOrCreate(
                ['variant_id' => $variant->id, 'unit_id' => $units[$item['unit']]->id],
                ['factor_to_base' => 1],
            );

            if (isset($item['box_price'])) {
                VariantUnit::query()->firstOrCreate(
                    ['variant_id' => $variant->id, 'unit_id' => $units['box']->id],
                    ['factor_to_base' => 24, 'price' => $item['box_price']],
                );
            }

            $stock = BranchStock::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'variant_id' => $variant->id],
                ['qty_base' => $item['stock']],
            );

            if ($stock->wasRecentlyCreated) {
                StockMovement::query()->create([
                    'branch_id' => $branch->id,
                    'variant_id' => $variant->id,
                    'created_by' => $admin->id,
                    'qty_base' => $item['stock'],
                    'type' => 'opening',
                    'reference_type' => 'opening',
                ]);
            }
        }
    }
}
