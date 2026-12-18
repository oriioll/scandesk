<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Cover the all-time sales-per-category dashboard endpoint.
 * @author Oriol Plazas
 * @since 1.0.0
 */
class DashboardSalesByCategoryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The endpoint requires an authenticated user.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function test_sales_by_category_requires_authentication(): void
    {
        $this->getJson('/api/dashboard/sales-by-category')->assertUnauthorized();
    }

    /**
     * Revenue and units are aggregated per category for the authenticated user only,
     * categories without sales come back at zero and soft-deleted products still count.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function test_sales_by_category_returns_revenue_and_units_per_category(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $food = Category::create(['name' => 'Food']);
        $drinks = Category::create(['name' => 'Drinks']);
        Category::create(['name' => 'Home']);

        $bread = $this->createProduct($user, $food, '111');
        $this->createSale($user, $bread, quantity: 2, unitPrice: '10.50');
        $this->createSale($user, $bread, quantity: 1, unitPrice: '3.25');

        // Sales of a soft-deleted product must keep counting towards its category.
        $juice = $this->createProduct($user, $drinks, '222');
        $this->createSale($user, $juice, quantity: 4, unitPrice: '2.00');
        $juice->delete();

        // Another user's sales in the same category must not leak into the totals.
        $otherBread = $this->createProduct($otherUser, $food, '111');
        $this->createSale($otherUser, $otherBread, quantity: 10, unitPrice: '99.00');

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/dashboard/sales-by-category')
            ->assertOk();

        $byCategory = collect($response->json('data'))->keyBy('categoryName');

        $this->assertSame($food->id, $byCategory['Food']['categoryId']);
        $this->assertSame('24.25', $byCategory['Food']['total_revenue']);
        $this->assertSame(3, $byCategory['Food']['total_units']);

        $this->assertSame('8.00', $byCategory['Drinks']['total_revenue']);
        $this->assertSame(4, $byCategory['Drinks']['total_units']);

        $this->assertSame('0.00', $byCategory['Home']['total_revenue']);
        $this->assertSame(0, $byCategory['Home']['total_units']);
    }

    /**
     * Create a product owned by the given user in the given category.
     * @param User $user Product owner.
     * @param Category $category Product category.
     * @param string $barcode Barcode, unique per owner.
     * @return Product Created product.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    private function createProduct(User $user, Category $category, string $barcode): Product
    {
        $product = new Product([
            'category_id' => $category->id,
            'barcode' => $barcode,
            'name' => 'Product ' . $barcode,
            'price' => '1.00',
            'stock' => 10,
        ]);
        // user_id is not fillable, so it is set explicitly.
        $product->forceFill(['user_id' => $user->id])->save();

        return $product;
    }

    /**
     * Record a sale of a product in a new order of the given user.
     * @param User $user Order owner.
     * @param Product $product Sold product.
     * @param int $quantity Units sold.
     * @param string $unitPrice Price per unit at sale time.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    private function createSale(User $user, Product $product, int $quantity, string $unitPrice): void
    {
        $order = new Order([
            'total_price' => number_format((float) $unitPrice * $quantity, 2, '.', ''),
            'idempotency_key' => uniqid('sale-', true),
        ]);
        // user_id is not fillable, so it is set explicitly.
        $order->forceFill(['user_id' => $user->id])->save();

        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'product_name' => $product->name,
        ]);
    }
}
