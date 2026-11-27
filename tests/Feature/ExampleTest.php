<?php

namespace Tests\Feature;

use App\Models\Branch;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Home')
            ->assertSee('Shop by category')
            ->assertSee('Categories')
            ->assertSee('See offers')
            ->assertSee(route('storefront.shop'), false);
    }

    public function test_store_category_menu_filters_the_product_collection(): void
    {
        $this->get(route('storefront.category', ['category' => 'drinks']))
            ->assertOk()
            ->assertSee('Citrus Sparkling Water')
            ->assertDontSee('Dark Chocolate')
            ->assertSee(route('storefront.category', ['category' => 'drinks']), false);
    }

    public function test_storefront_has_separate_shop_categories_offers_cart_and_checkout_pages(): void
    {
        $this->get(route('storefront.shop'))->assertOk()->assertSee('Shop the collection');
        $this->get(route('storefront.categories'))->assertOk()->assertSee('Shop by category');
        $this->get(route('storefront.offers'))
            ->assertOk()
            ->assertSee('Offers & bundle savings', false)
            ->assertSee('Save Rs 280.00')
            ->assertSee('Add pack to cart +');
        $this->get(route('storefront.cart'))
            ->assertOk()
            ->assertSee('Your shopping cart')
            ->assertSee('Your cart is empty');
        $this->get(route('storefront.checkout'))->assertOk()->assertSee('Make it yours.');
    }

    public function test_branch_selection_uses_a_clean_category_path(): void
    {
        $branch = Branch::query()->where('code', 'MAIN')->firstOrFail();

        $this->post(route('storefront.branch'), [
            'branch_id' => $branch->id,
            'page' => 'category',
            'category' => 'drinks',
        ])->assertRedirect(route('storefront.category', ['category' => 'drinks']))
            ->assertSessionHas('store_branch_id', $branch->id);
    }
}
