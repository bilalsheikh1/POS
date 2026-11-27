<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\BusinessExpense;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPrice;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variant;
use App\Models\VariantUnit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ErpWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_pages_require_a_staff_login(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_staff_can_sign_in_and_sign_out(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();

        $this->post(route('login.store'), [
            'email' => 'admin@snap.local',
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inactive_staff_are_logged_out_of_existing_sessions(): void
    {
        $staff = User::factory()->create([
            'role' => 'sales',
            'is_active' => false,
        ]);

        $this->actingAs($staff)->get(route('admin.orders.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_pos_sale_records_payment_and_deducts_stock_in_the_selected_unit(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $box = Unit::query()->where('short_name', 'box')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'discount' => 100,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $box->id,
                'quantity' => 1,
            ]],
        ]);

        $order = Order::query()->where('source', 'pos')->firstOrFail();

        $response->assertRedirect(route('admin.orders.show', $order));
        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Items ordered');

        $this->assertSame('completed', $order->status);
        $this->assertSame('approved', $order->approval_status);
        $this->assertNull($order->reviewed_by);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('2500.00', $order->total);
        $this->assertSame('24.000', $order->items->first()->qty_base);
        $this->assertSame('24.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertDatabaseHas('stock_movements', [
            'reference_type' => 'order',
            'reference_id' => $order->id,
            'type' => 'pos_sale',
            'qty_base' => -24,
        ]);
    }

    public function test_online_checkout_reserves_stock_and_cancellation_returns_it(): void
    {
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $each = Unit::query()->where('short_name', 'ea')->firstOrFail();

        CustomerPrice::query()->create([
            'customer_id' => $customer->id,
            'variant_id' => $variant->id,
            'unit_id' => $each->id,
            'rate' => 300,
        ]);

        $response = $this->post(route('storefront.place-order'), [
            'name' => 'Ayesha Khan',
            'phone' => '+923001234567',
            'email' => 'ayesha@example.test',
            'address' => '12 Garden Road, Lahore',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $each->id,
                'quantity' => 2,
            ]],
        ]);

        $order = Order::query()->where('source', 'online')->firstOrFail();

        $response->assertRedirect(route('storefront.confirmation'));
        $this->get(route('storefront.confirmation'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Ayesha Khan');
        $this->assertSame('pending', $order->status);
        $this->assertSame('pending', $order->approval_status);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame('600.00', $order->total);
        $this->assertSame('300.00', $order->items->first()->unit_price);
        $this->assertSame('Ayesha Khan', $order->contact_name);
        $this->assertSame('+923001234567', $order->contact_phone);
        $this->assertSame('+920000000001', $customer->fresh()->phone);
        $this->assertSame('30.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));

        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $this->actingAs($admin)->from(route('admin.orders.show', $order))
            ->post(route('admin.orders.status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors('status');

        $this->post(route('admin.orders.approval', $order), [
            'decision' => 'approve',
            'approval_comment' => 'Order details checked.',
        ])->assertRedirect();
        $this->assertSame('approved', $order->fresh()->approval_status);
        $this->assertSame('processing', $order->fresh()->status);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), [
            'status' => 'cancelled',
        ])->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_staff_pos_orders_wait_for_admin_approval_and_can_be_approved(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();
        $staff = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $staff->customers()->sync([$customer->id]);

        $this->actingAs($staff)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('created_by', $staff->id)->firstOrFail();
        $this->assertSame('pending', $order->approval_status);
        $this->assertSame('pending', $order->status);
        $this->assertSame('47.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));

        $this->actingAs($staff)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('waiting for admin approval');
        $this->post(route('admin.orders.approval', $order), [
            'decision' => 'approve',
        ])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Approve order')
            ->assertSee('Reject order');
        $this->post(route('admin.orders.approval', $order), [
            'decision' => 'approve',
            'approval_comment' => 'Outlet price checked.',
        ])->assertRedirect();

        $this->assertSame('approved', $order->fresh()->approval_status);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('Outlet price checked.', $order->fresh()->approval_comment);
        $this->assertSame($admin->id, $order->fresh()->reviewed_by);
    }

    public function test_rejecting_a_staff_order_requires_a_reason_and_returns_stock_and_payment_credit(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();
        $staff = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $staff->customers()->sync([$customer->id]);

        $this->actingAs($staff)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('created_by', $staff->id)->firstOrFail();
        $stockBeforeReview = BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base');

        $this->actingAs($admin)->from(route('admin.orders.show', $order))
            ->post(route('admin.orders.approval', $order), ['decision' => 'reject'])
            ->assertSessionHasErrors('approval_comment');
        $this->assertSame('pending', $order->fresh()->approval_status);
        $this->assertSame($stockBeforeReview, BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));

        $this->post(route('admin.orders.approval', $order), [
            'decision' => 'reject',
            'approval_comment' => 'Duplicate sale, please contact the outlet.',
        ])->assertRedirect();

        $this->assertSame('rejected', $order->fresh()->approval_status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('Duplicate sale, please contact the outlet.', $order->fresh()->approval_comment);
        $this->assertSame('48.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertSame($order->total, $customer->fresh()->credit_balance);
        $this->assertDatabaseHas('customer_credit_transactions', [
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => 'issued',
            'amount' => 120,
        ]);
        $this->actingAs($staff)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Duplicate sale, please contact the outlet.');
    }

    public function test_unapproved_credit_orders_cannot_be_recovered_or_returned(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $customer->update(['credit_limit' => 5000]);
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();
        $staff = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $staff->customers()->sync([$customer->id]);

        $this->actingAs($staff)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('created_by', $staff->id)->firstOrFail();
        $this->actingAs($admin)->get(route('admin.receivables.index'))
            ->assertOk()
            ->assertDontSee($order->order_number);
        $this->post(route('admin.receivables.payments.store', $order), [
            'amount' => 20,
            'method' => 'cash',
        ])->assertSessionHasErrors('amount');
        $this->get(route('admin.returns.create', $order))->assertNotFound();

        $this->post(route('admin.orders.approval', $order), ['decision' => 'approve'])->assertRedirect();

        $this->get(route('admin.receivables.index'))
            ->assertOk()
            ->assertSee($order->order_number);
        $this->get(route('admin.returns.create', $order))->assertOk();
    }

    public function test_failed_pos_sale_does_not_create_an_order_or_change_stock(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'LFS-001')->firstOrFail();
        $each = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->actingAs($admin)->from(route('admin.pos.index'))->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $each->id,
                'quantity' => 99,
            ]],
        ])->assertRedirect(route('admin.pos.index'))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('8.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_staff_can_add_a_branch_and_transfer_stock_atomically(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $mainBranch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.branches.store'), [
            'name' => 'North Store',
            'code' => 'north-01',
            'address' => 'North district',
        ])->assertRedirect(route('admin.branches.index'));

        $northBranch = Branch::query()->where('code', 'NORTH-01')->firstOrFail();

        $this->post(route('admin.inventory.transfers.store'), [
            'from_branch_id' => $mainBranch->id,
            'to_branch_id' => $northBranch->id,
            'variant_id' => $variant->id,
            'quantity' => 4,
        ])->assertRedirect();

        $this->assertSame('28.000', BranchStock::query()
            ->where('branch_id', $mainBranch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertSame('4.000', BranchStock::query()
            ->where('branch_id', $northBranch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertDatabaseHas('stock_transfers', [
            'from_branch_id' => $mainBranch->id,
            'to_branch_id' => $northBranch->id,
            'status' => 'completed',
        ]);
    }

    public function test_new_products_create_a_variant_and_opening_stock_movement(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $category = Category::query()->where('slug', 'drinks')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'category_id' => $category->id,
            'name' => 'Ginger Lime Soda',
            'variant_name' => '250 ml can',
            'sku' => 'DRK-NEW-01',
            'base_unit_id' => $unit->id,
            'default_price' => 140,
            'cost_price' => 65,
            'branch_id' => $branch->id,
            'opening_stock' => 13.5,
        ])->assertRedirect(route('admin.products.index'));

        $variant = Variant::query()->where('sku', 'DRK-NEW-01')->firstOrFail();

        $this->assertSame('13.500', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertDatabaseHas('stock_movements', [
            'branch_id' => $branch->id,
            'variant_id' => $variant->id,
            'type' => 'opening',
            'qty_base' => 13.5,
        ]);
    }

    public function test_products_and_variants_can_be_updated_and_product_deletion_preserves_history(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $category = Category::query()->where('slug', 'drinks')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $product = $variant->product;

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'category_id' => $category->id,
            'name' => 'Updated Sparkling Water',
            'measurement_title' => '330 ml can',
            'is_active' => 1,
        ])->assertRedirect(route('admin.products.index'));

        $this->put(route('admin.products.variants.update', [$product, $variant]), [
            'name' => '330 ml can',
            'sku' => 'DRK-001-UPDATED',
            'default_price' => 135,
            'cost_price' => 58,
        ])->assertRedirect(route('admin.products.index'));

        $this->assertSame('Updated Sparkling Water', $product->fresh()->name);
        $this->assertSame('135.00', $variant->fresh()->default_price);
        $this->assertSame('DRK-001-UPDATED', $variant->fresh()->sku);

        StockMovement::query()->create([
            'branch_id' => Branch::query()->where('code', 'MAIN')->value('id'),
            'variant_id' => $variant->id,
            'created_by' => $admin->id,
            'qty_base' => 2,
            'type' => 'opening',
        ]);

        $this->delete(route('admin.products.destroy', $product))
            ->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['id' => $product->id]);

        $emptyProduct = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Unused Sample Product',
            'slug' => 'unused-sample-product',
            'is_active' => true,
        ]);
        $emptyVariant = Variant::query()->create([
            'product_id' => $emptyProduct->id,
            'base_unit_id' => Unit::query()->where('short_name', 'can')->value('id'),
            'name' => 'Single can',
            'sku' => 'UNUSED-SAMPLE-01',
            'default_price' => 1,
            'cost_price' => 1,
        ]);
        VariantUnit::query()->create([
            'variant_id' => $emptyVariant->id,
            'unit_id' => $emptyVariant->base_unit_id,
            'factor_to_base' => 1,
        ]);

        $this->delete(route('admin.products.destroy', $emptyProduct))
            ->assertRedirect(route('admin.products.index'));
        $this->assertDatabaseMissing('products', ['id' => $emptyProduct->id]);
    }

    public function test_outlets_can_be_updated_and_unused_accounts_deleted_safely(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $outlet = Customer::query()->create([
            'name' => 'Temporary Outlet',
            'customer_type' => 'shop',
            'credit_limit' => 1000,
            'credit_balance' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->put(route('admin.customers.update', $outlet), [
            'name' => 'Updated Temporary Outlet',
            'customer_type' => 'restaurant',
            'phone' => '',
            'email' => '',
            'address' => '',
            'credit_limit' => 2500,
            'is_active' => 1,
        ])->assertRedirect(route('admin.customers.index'));

        $this->assertSame('Updated Temporary Outlet', $outlet->fresh()->name);
        $this->assertSame('2500.00', $outlet->fresh()->credit_limit);

        $this->delete(route('admin.customers.destroy', $outlet))
            ->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $outlet->id]);

        $assignedOutlet = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $this->createCreditOrder(
            $assignedOutlet,
            Branch::query()->where('code', 'MAIN')->firstOrFail(),
            $admin,
            'OUTLET-DELETE-TEST-01',
        );
        $this->delete(route('admin.customers.destroy', $assignedOutlet))
            ->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('customers', ['id' => $assignedOutlet->id]);
    }

    public function test_staff_profiles_can_be_updated_and_only_unused_accounts_deleted(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $secondOutlet = Customer::query()->where('name', 'Corner Shop')->firstOrFail();
        $thirdOutlet = Customer::query()->create([
            'name' => 'Third Assigned Outlet',
            'customer_type' => 'restaurant',
            'credit_limit' => 0,
            'credit_balance' => 0,
            'is_active' => true,
        ]);
        $fourthOutlet = Customer::query()->create([
            'name' => 'Fourth Assigned Outlet',
            'customer_type' => 'shop',
            'credit_limit' => 0,
            'credit_balance' => 0,
            'is_active' => true,
        ]);
        $outletIds = [$customer->id, $secondOutlet->id, $thirdOutlet->id, $fourthOutlet->id];
        $staff = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $staff->customers()->sync([$customer->id]);

        $this->actingAs($admin)->from(route('admin.staff.index'))->put(route('admin.staff.assignment.update', $staff), [
            'name' => 'Updated Sales Rep',
            'email' => 'updated.sales@example.test',
            'phone' => '+923001112233',
            'address' => 'Lahore',
            'password' => 'temporary-secret',
            'password_confirmation' => 'temporary-secret',
            'is_active' => 1,
            'customer_ids' => $outletIds,
        ])->assertRedirect(route('admin.staff.index').'#staff-'.$staff->id);

        $this->assertSame('Updated Sales Rep', $staff->fresh()->name);
        $this->assertTrue(Hash::check('temporary-secret', $staff->fresh()->password));
        $this->assertEqualsCanonicalizing($outletIds, $staff->fresh()->customers->modelKeys());
        $this->get(route('admin.staff.index'))->assertOk()
            ->assertSee('type="checkbox" name="customer_ids[]"', false)
            ->assertSee('Select as many as needed; no Ctrl key required.');

        $this->delete(route('admin.staff.destroy', $staff))
            ->assertRedirect(route('admin.staff.index'));
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);

        $staffWithHistory = User::factory()->create(['role' => 'sales']);
        $this->createCreditOrder(
            $customer,
            Branch::query()->where('code', 'MAIN')->firstOrFail(),
            $staffWithHistory,
            'STAFF-DELETE-TEST-01',
        );

        $this->delete(route('admin.staff.destroy', $staffWithHistory))
            ->assertSessionHasErrors('staff');
        $this->assertDatabaseHas('users', ['id' => $staffWithHistory->id]);
    }

    public function test_legacy_staff_role_accounts_are_visible_and_editable(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $staff = User::factory()->create([
            'name' => 'Legacy Staff Account',
            'role' => 'staff',
            'is_active' => true,
        ]);
        $staff->customers()->sync([$customer->id]);

        $this->actingAs($admin)->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee($staff->name)
            ->assertSee('type="checkbox" name="customer_ids[]"', false);

        $this->put(route('admin.staff.assignment.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'phone' => '',
            'address' => '',
            'is_active' => 1,
            'customer_ids' => [$customer->id],
        ])->assertRedirect(route('admin.staff.index').'#staff-'.$staff->id);

        $this->assertTrue($staff->fresh()->isSales());
    }

    public function test_receiving_a_supplier_delivery_adds_stock_and_records_a_receipt(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.inventory.receipts.store'), [
            'supplier_name' => 'City Wholesale',
            'supplier_reference' => 'INV-2048',
            'branch_id' => $branch->id,
            'items' => [
                [
                    'variant_id' => $variant->id,
                    'quantity' => 12,
                    'unit_cost' => 185,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('stock_receipts', [
            'supplier_name' => 'City Wholesale',
            'supplier_reference' => 'INV-2048',
            'branch_id' => $branch->id,
            'total_cost' => 2220,
        ]);
        $this->assertSame('44.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertDatabaseHas('stock_movements', [
            'branch_id' => $branch->id,
            'variant_id' => $variant->id,
            'type' => 'purchase_received',
            'qty_base' => 12,
        ]);
    }

    public function test_receipt_rejects_duplicate_products_without_changing_stock(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();

        $this->actingAs($admin)->from(route('admin.inventory.index'))->post(route('admin.inventory.receipts.store'), [
            'supplier_name' => 'City Wholesale',
            'branch_id' => $branch->id,
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2, 'unit_cost' => 185],
                ['variant_id' => $variant->id, 'quantity' => 3, 'unit_cost' => 185],
            ],
        ])->assertRedirect(route('admin.inventory.index'))
            ->assertSessionHasErrors('items.1.variant_id');

        $this->assertDatabaseCount('stock_receipts', 0);
        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_inventory_page_explains_and_lists_stock_receiving_and_movement_history(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Receive supplier delivery')
            ->assertSee('Stock movement history')
            ->assertSee('Positive adds stock; negative removes it.');
    }

    public function test_outlet_specific_price_is_used_for_a_pos_sale(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $can = Unit::query()->where('short_name', 'can')->firstOrFail();

        CustomerPrice::query()->create([
            'customer_id' => $customer->id,
            'variant_id' => $variant->id,
            'unit_id' => $can->id,
            'rate' => 95,
        ]);

        $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $can->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('source', 'pos')->firstOrFail();
        $this->assertSame('95.00', $order->items->first()->unit_price);
        $this->assertSame('95.00', $order->total);
    }

    public function test_credit_sale_respects_the_outlets_credit_limit_without_consuming_stock(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $customer->update(['credit_limit' => 100]);
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $can = Unit::query()->where('short_name', 'can')->firstOrFail();

        $this->actingAs($admin)->from(route('admin.pos.index'))->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'credit',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $can->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect(route('admin.pos.index'))
            ->assertSessionHasErrors('customer_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('48.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_staff_only_sees_and_opens_orders_for_their_assigned_outlet(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $staffCustomer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $otherCustomer = Customer::query()->where('name', 'Corner Shop')->firstOrFail();
        $thirdCustomer = Customer::query()->create([
            'name' => 'Third Outlet',
            'customer_type' => 'shop',
            'credit_limit' => 1000,
            'is_active' => true,
        ]);
        $staff = User::factory()->create([
            'role' => 'sales',
            'is_active' => true,
        ]);
        $staff->customers()->sync([$staffCustomer->id, $otherCustomer->id]);
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();

        $assignedOrder = $this->createCreditOrder($staffCustomer, $branch, $admin, 'POS-ASSIGNED-001');
        $secondAssignedOrder = $this->createCreditOrder($otherCustomer, $branch, $admin, 'POS-ASSIGNED-002');
        $otherOrder = $this->createCreditOrder($thirdCustomer, $branch, $admin, 'POS-OTHER-001');

        $this->actingAs($staff)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($assignedOrder->order_number)
            ->assertSee($secondAssignedOrder->order_number)
            ->assertDontSee($otherOrder->order_number);

        $this->get(route('admin.orders.show', $otherOrder))->assertNotFound();
        $this->get(route('admin.orders.show', $assignedOrder))->assertOk();
        $this->get(route('admin.returns.index'))
            ->assertOk()
            ->assertSee($assignedOrder->order_number)
            ->assertSee($secondAssignedOrder->order_number)
            ->assertDontSee($otherOrder->order_number);
        $this->get(route('admin.returns.create', $otherOrder))->assertNotFound();
        $this->get(route('admin.returns.create', $assignedOrder))->assertOk();
        $this->get(route('admin.pos.index', ['customer_id' => $otherCustomer->id]))->assertOk()->assertSee($otherCustomer->name);

        $this->get(route('admin.receivables.index'))
            ->assertOk()
            ->assertSee($assignedOrder->order_number)
            ->assertSee($secondAssignedOrder->order_number)
            ->assertDontSee($otherOrder->order_number);

        $this->post(route('admin.receivables.payments.store', $otherOrder), [
            'amount' => 10,
            'method' => 'cash',
        ])->assertNotFound();
    }

    public function test_sales_staff_can_be_created_with_contact_details_and_multiple_outlets(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $outlets = Customer::query()->whereIn('name', ['Green Table Restaurant', 'Corner Shop'])->get();

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'name' => 'Ali Khan',
            'email' => 'ali.staff@example.test',
            'phone' => '+923001111111',
            'address' => 'Model Town',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'customer_ids' => $outlets->pluck('id')->all(),
        ])->assertRedirect(route('admin.staff.index'));

        $staff = User::query()->where('email', 'ali.staff@example.test')->firstOrFail();
        $this->assertSame('Ali Khan', $staff->name);
        $this->assertSame('+923001111111', $staff->phone);
        $this->assertSame(2, $staff->customers()->count());
        $this->assertNotEmpty($staff->employee_code);
        $this->assertDatabaseHas('customer_user', [
            'user_id' => $staff->id,
            'customer_id' => $outlets->firstWhere('name', 'Green Table Restaurant')->id,
        ]);
    }

    public function test_pos_rejects_a_sale_without_an_outlet_account(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->actingAs($admin)->from(route('admin.pos.index'))->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect(route('admin.pos.index'))
            ->assertSessionHasErrors('customer_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_online_checkout_rejects_an_order_without_an_outlet_account(): void
    {
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->from(route('storefront.checkout'))->post(route('storefront.place-order'), [
            'name' => 'Ayesha Khan',
            'phone' => '+923001234567',
            'address' => '12 Garden Road, Lahore',
            'branch_id' => $branch->id,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect(route('storefront.checkout'))
            ->assertSessionHasErrors('customer_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, Customer::query()->count());
    }

    public function test_checkout_shows_only_the_selected_outlets_custom_prices(): void
    {
        $greenTable = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $cornerShop = Customer::query()->where('name', 'Corner Shop')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        CustomerPrice::query()->create([
            'customer_id' => $greenTable->id,
            'variant_id' => $variant->id,
            'unit_id' => $unit->id,
            'rate' => 271,
        ]);
        CustomerPrice::query()->create([
            'customer_id' => $cornerShop->id,
            'variant_id' => $variant->id,
            'unit_id' => $unit->id,
            'rate' => 183,
        ]);

        $this->withSession(['store_customer_id' => $greenTable->id])
            ->get(route('storefront.checkout'))
            ->assertOk()
            ->assertSee('271')
            ->assertDontSee('183');

        $this->post(route('storefront.customer'), ['customer_id' => $cornerShop->id])
            ->assertRedirect(route('storefront.checkout'))
            ->assertSessionHas('store_customer_id', $cornerShop->id);

        $this->get(route('storefront.checkout'))
            ->assertOk()
            ->assertSee('183')
            ->assertDontSee('271');
    }

    public function test_returns_restock_items_adjust_invoice_and_apply_excess_as_outlet_credit(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('source', 'pos')->firstOrFail();
        $item = $order->items->firstOrFail();

        $this->get(route('admin.returns.index', ['phone' => $customer->phone]))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($customer->phone);
        $this->get(route('admin.returns.index', ['invoice' => $order->order_number]))
            ->assertOk()
            ->assertSee($order->order_number);
        $this->get(route('admin.returns.index', [
            'from_date' => $order->created_at->toDateString(),
            'to_date' => $order->created_at->toDateString(),
        ]))->assertOk()->assertSee($order->order_number);

        $this->post(route('admin.returns.store', $order), [
            'reason' => 'One item was damaged',
            'items' => [$item->id => 1],
        ])->assertRedirect(route('admin.returns.index', ['invoice' => $order->order_number]));

        $this->assertDatabaseHas('sales_returns', [
            'order_id' => $order->id,
            'total_amount' => 350,
            'customer_credit_amount' => 350,
        ]);
        $this->assertSame('350.00', $order->fresh()->returned_amount);
        $this->assertSame(0.0, $order->fresh()->balance_due);
        $this->assertSame('350.00', $customer->fresh()->credit_balance);
        $this->assertSame('31.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertDatabaseHas('stock_movements', [
            'reference_type' => 'sales_return',
            'type' => 'sales_return',
            'qty_base' => 1,
        ]);

        $this->from(route('admin.returns.create', $order))->post(route('admin.returns.store', $order), [
            'reason' => 'Trying to return more than was sold',
            'items' => [$item->id => 2],
        ])->assertRedirect(route('admin.returns.create', $order))
            ->assertSessionHasErrors('items.'.$item->id);

        $this->assertDatabaseCount('sales_returns', 1);
        $this->assertSame('31.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));

        $this->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $creditOrder = Order::query()->where('id', '!=', $order->id)->firstOrFail();
        $this->assertSame('350.00', $creditOrder->paid_amount);
        $this->assertSame('0.00', $customer->fresh()->credit_balance);
        $this->assertDatabaseHas('order_payments', [
            'order_id' => $creditOrder->id,
            'method' => 'store_credit',
            'amount' => 350,
        ]);
    }

    public function test_cancelling_an_order_after_a_partial_return_does_not_restore_returned_stock_twice(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->post(route('storefront.place-order'), [
            'name' => 'Ayesha Khan',
            'phone' => '+923001234567',
            'address' => '12 Garden Road, Lahore',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
            ]],
        ])->assertRedirect(route('storefront.confirmation'));

        $order = Order::query()->where('source', 'online')->firstOrFail();
        $item = $order->items->firstOrFail();

        $this->actingAs($admin)->post(route('admin.orders.approval', $order), [
            'decision' => 'approve',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.returns.store', $order), [
            'reason' => 'One item was damaged',
            'items' => [$item->id => 1],
        ])->assertRedirect();

        $this->post(route('admin.orders.status', $order), ['status' => 'cancelled'])->assertRedirect();

        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_cancelling_a_paid_online_order_restores_payment_as_outlet_credit(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->post(route('storefront.place-order'), [
            'name' => 'Ayesha Khan',
            'phone' => '+923001234567',
            'address' => '12 Garden Road, Lahore',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
            ]],
        ])->assertRedirect(route('storefront.confirmation'));

        $order = Order::query()->where('source', 'online')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.orders.approval', $order), [
            'decision' => 'approve',
        ])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.receivables.payments.store', $order), [
            'amount' => 250,
            'method' => 'cash',
        ])->assertRedirect(route('admin.receivables.index'));

        $this->post(route('admin.orders.status', $order), ['status' => 'cancelled'])->assertRedirect();

        $this->assertSame('250.00', $customer->fresh()->credit_balance);
        $this->assertSame(0.0, $order->fresh()->balance_due);
        $this->assertDatabaseHas('customer_credit_transactions', [
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'type' => 'issued',
            'amount' => 250,
        ]);
        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_free_items_can_be_returned_and_restocked(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'SNK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'ea')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'discount' => 350,
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 1,
            ]],
        ])->assertRedirect();

        $order = Order::query()->where('source', 'pos')->firstOrFail();
        $item = $order->items->firstOrFail();

        $this->post(route('admin.returns.store', $order), [
            'reason' => 'Free promotional item returned',
            'items' => [$item->id => 1],
        ])->assertRedirect();

        $this->assertDatabaseHas('sales_returns', [
            'order_id' => $order->id,
            'total_amount' => 0,
        ]);
        $this->assertSame('32.000', BranchStock::query()
            ->where('branch_id', $branch->id)
            ->where('variant_id', $variant->id)
            ->value('qty_base'));
    }

    public function test_credit_recovery_accepts_partial_and_final_payments(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $order = $this->createCreditOrder($customer, $branch, $admin, 'POS-CREDIT-001', 1000);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Recover payment')
            ->assertSee('Balance due');

        $this->actingAs($admin)->post(route('admin.receivables.payments.store', $order), [
            'amount' => 400,
            'method' => 'bank_transfer',
            'reference' => 'BANK-001',
        ])->assertRedirect(route('admin.receivables.index'));

        $this->assertSame('400.00', $order->fresh()->paid_amount);
        $this->assertSame('partial', $order->fresh()->payment_status);

        $this->post(route('admin.receivables.payments.store', $order), [
            'amount' => 600,
            'method' => 'cash',
        ])->assertRedirect(route('admin.receivables.index'));

        $this->assertSame('1000.00', $order->fresh()->paid_amount);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('order_payments', 2);
    }

    public function test_admin_outlet_and_staff_screens_render(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Edit product')
            ->assertSee('Delete')
            ->assertSee('data-confirm', false);
        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Outlet-specific product rates')
            ->assertSee('Edit outlet details')
            ->assertSee('Delete outlet');
        $staff = User::factory()->create(['role' => 'sales']);
        $staff->customers()->sync([
            Customer::query()->where('name', 'Green Table Restaurant')->value('id'),
        ]);
        $this->get(route('admin.staff.index'))
            ->assertOk()
            ->assertSee('Add a staff member')
            ->assertSee('Edit staff')
            ->assertSee('data-confirm', false);
        $this->get(route('admin.receivables.index'))
            ->assertOk()
            ->assertSee('Credit recovery');
    }

    public function test_admin_report_shows_net_profit_after_returns_and_expenses(): void
    {
        $this->travelTo('2026-03-15 12:00:00');
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
            ]],
        ])->assertRedirect();

        $order = Order::query()->whereDate('created_at', '2026-03-15')->firstOrFail();
        $orderItem = $order->items()->firstOrFail();
        $this->assertSame('55.00', $orderItem->fresh()->unit_cost_base);
        $this->assertFalse($orderItem->fresh()->cost_is_estimated);

        $this->post(route('admin.returns.store', $order), [
            'reason' => 'Damaged packaging',
            'items' => [$orderItem->id => 1],
        ])->assertRedirect();

        $salesReturnItem = $orderItem->salesReturnItems()->firstOrFail();
        $this->assertSame('55.00', $salesReturnItem->fresh()->unit_cost_base);

        $this->post(route('admin.reports.expenses.store'), [
            'category' => 'Utilities',
            'description' => 'Daily electricity',
            'amount' => 25,
            'expense_date' => '2026-03-15',
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
        ])->assertRedirect();

        $expense = BusinessExpense::query()->firstOrFail();
        $this->put(route('admin.reports.expenses.update', $expense), [
            'category' => 'Utilities',
            'description' => 'Electricity',
            'amount' => 20,
            'expense_date' => '2026-03-15',
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
        ])->assertRedirect();

        $this->assertSame('20.00', $expense->fresh()->amount);
        $this->assertDatabaseHas('business_expenses', [
            'amount' => 20,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
        ]);

        $this->get(route('admin.reports.index', [
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-15',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ]))->assertOk()
            ->assertSee('Gross sales')
            ->assertSee('Sales returns')
            ->assertSee('Net sales')
            ->assertSee('Cost of goods sold')
            ->assertSee('Gross profit')
            ->assertSee('Operating expenses')
            ->assertSee('Net profit')
            ->assertSee('Rs 240.00')
            ->assertSee('Rs 120.00')
            ->assertSee('Rs 55.00')
            ->assertSee('Rs 65.00')
            ->assertSee('Rs 20.00')
            ->assertSee('Rs 45.00')
            ->assertSee('data-confirm', false);

        $this->delete(route('admin.reports.expenses.destroy', $expense), [
            'report_start_date' => '2026-03-15',
            'report_end_date' => '2026-03-15',
            'report_customer_id' => $customer->id,
            'report_branch_id' => $branch->id,
        ])->assertRedirect(route('admin.reports.index', [
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-15',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ]));

        $this->assertDatabaseMissing('business_expenses', ['id' => $expense->id]);
    }

    public function test_report_includes_outlets_with_returns_but_no_sales_in_the_selected_period(): void
    {
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $customer = Customer::query()->where('name', 'Green Table Restaurant')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $variant = Variant::query()->where('sku', 'DRK-001')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'can')->firstOrFail();

        $this->travelTo('2026-03-14 12:00:00');
        $this->actingAs($admin)->post(route('admin.pos.store'), [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash',
            'items' => [[
                'variant_id' => $variant->id,
                'unit_id' => $unit->id,
                'quantity' => 2,
            ]],
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->travelTo('2026-03-15 12:00:00');
        $this->post(route('admin.returns.store', $order), [
            'reason' => 'Damaged packaging',
            'items' => [$order->items()->value('id') => 1],
        ])->assertRedirect();

        $this->get(route('admin.reports.index', [
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-15',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
        ]))->assertOk()
            ->assertSee($customer->name)
            ->assertSee('Rs 120.00')
            ->assertSee('Rs -120.00');
    }

    public function test_staff_reports_are_limited_to_assigned_outlets_and_hide_profit_data(): void
    {
        $this->travelTo('2026-03-15 12:00:00');
        $admin = User::query()->where('email', 'admin@snap.local')->firstOrFail();
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();
        $assignedOutlet = Customer::query()->create([
            'name' => 'Assigned Outlet',
            'customer_type' => 'restaurant',
            'credit_limit' => 0,
            'credit_balance' => 0,
            'is_active' => true,
        ]);
        $otherOutlet = Customer::query()->create([
            'name' => 'Private Outlet',
            'customer_type' => 'shop',
            'credit_limit' => 0,
            'credit_balance' => 0,
            'is_active' => true,
        ]);
        $staff = User::factory()->create(['role' => 'sales', 'is_active' => true]);
        $staff->customers()->sync([$assignedOutlet->id]);

        $assignedOrder = $this->createCreditOrder($assignedOutlet, $branch, $admin, 'REPORT-ASSIGNED-01', 120);
        $privateOrder = $this->createCreditOrder($otherOutlet, $branch, $admin, 'REPORT-PRIVATE-01', 900);

        $this->actingAs($staff)->get(route('admin.reports.index', [
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-15',
        ]))->assertOk()
            ->assertSee($assignedOutlet->name)
            ->assertDontSee($otherOutlet->name)
            ->assertDontSee('Gross profit')
            ->assertDontSee('Cost of goods sold')
            ->assertSee('Rs 120.00')
            ->assertDontSee('Rs 900.00');

        $this->get(route('admin.reports.index', [
            'start_date' => '2026-03-15',
            'end_date' => '2026-03-15',
            'customer_id' => $otherOutlet->id,
        ]))->assertSessionHasErrors('customer_id');

        $this->post(route('admin.reports.expenses.store'), [])->assertForbidden();
    }

    private function createCreditOrder(Customer $customer, Branch $branch, User $admin, string $number, float $total = 100): Order
    {
        return Order::query()->create([
            'order_number' => $number,
            'source' => 'pos',
            'status' => 'completed',
            'payment_status' => 'unpaid',
            'payment_method' => 'credit',
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'created_by' => $admin->id,
            'approval_status' => 'approved',
            'subtotal' => $total,
            'discount' => 0,
            'tax' => 0,
            'total' => $total,
            'paid_amount' => 0,
        ]);
    }
}
