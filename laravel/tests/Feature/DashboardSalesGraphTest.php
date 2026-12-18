<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Cover the sales graph dashboard endpoint.
 * @author Oriol Plazas
 * @since 1.0.0
 */
class DashboardSalesGraphTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The endpoint requires an authenticated user.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function test_sales_graph_requires_authentication(): void
    {
        $this->getJson('/api/dashboard/sales-graph')->assertUnauthorized();
    }

    /**
     * Revenue and orders are returned for each of the last 7 days, in order,
     * for the authenticated user only, with zero sales on days without orders.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function test_sales_graph_returns_revenue_and_orders_of_the_last_seven_days(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Sales of today and of the first day of the window count.
        $this->createSale($user, '10.50', daysAgo: 0);
        $this->createSale($user, '3.25', daysAgo: 0);
        $this->createSale($user, '8.00', daysAgo: 6);

        // Sales before the window and sales of another user do not count.
        $this->createSale($user, '99.00', daysAgo: 7);
        $this->createSale($otherUser, '99.00', daysAgo: 0);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/dashboard/sales-graph')
            ->assertOk();

        $days = $response->json('data');

        $this->assertCount(7, $days);
        $this->assertSame(today()->subDays(6)->toDateString(), $days[0]['date']);
        $this->assertSame('8.00', $days[0]['total_revenue']);
        $this->assertSame(1, $days[0]['total_orders']);

        // Days without sales come back at zero.
        $this->assertSame(today()->subDays(5)->toDateString(), $days[1]['date']);
        $this->assertSame('0.00', $days[1]['total_revenue']);
        $this->assertSame(0, $days[1]['total_orders']);

        $this->assertSame(today()->toDateString(), $days[6]['date']);
        $this->assertSame('13.75', $days[6]['total_revenue']);
        $this->assertSame(2, $days[6]['total_orders']);
    }

    /**
     * Record a sale of the given user, the given days ago.
     * @param User $user Order owner.
     * @param string $totalPrice Total price of the order.
     * @param int $daysAgo Days ago the order was created.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    private function createSale(User $user, string $totalPrice, int $daysAgo): void
    {
        $order = new Order([
            'total_price' => $totalPrice,
            'idempotency_key' => uniqid('sale-', true),
        ]);
        // user_id and the timestamps are not fillable, so they are set explicitly.
        $order->forceFill([
            'user_id' => $user->id,
            'created_at' => today()->subDays($daysAgo)->setTime(12, 0),
            'updated_at' => today()->subDays($daysAgo)->setTime(12, 0),
        ])->save();
    }
}
