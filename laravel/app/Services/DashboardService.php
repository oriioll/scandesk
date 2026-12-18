<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Services\CategoryService;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/**
 * Calculate product and sales indicators for the dashboard.
 *
 * @author Oriol Plazas
 * @since 1.0.0
 */
class DashboardService
{

    /**
     * Create the service with its category service.
     * @param CategoryService $categoryService category service object.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function __construct(private CategoryService $categoryService) {}

    /**
     * Aggregated KPIs for the user's dashboard.
     *
     * @param User $user Owner whose dashboard data is requested.
     * @return array{total_products: int, out_of_stock: int, low_stock: int, today_orders: int, today_revenue: string} Dashboard indicator values.
     * @throws ApiException when KPI data cannot be calculated.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function getKpis(User $user): array
    {
        try {
            $products = $this->productCounters($user);
            $today = $this->todaySales($user);

            return [
                'total_products' => (int) ($products->total ?? 0),
                'out_of_stock'   => (int) ($products->out_of_stock ?? 0),
                'low_stock'      => (int) ($products->low_stock ?? 0),
                'today_orders'   => (int) ($today->orders ?? 0),
                'today_revenue'  => (string) ($today->revenue ?? '0.00'),
            ];
        } catch (QueryException | PDOException $e) {
            throw new ApiException(
                message: 'A database error occurred while calculating KPIs.',
                errorCode: 'DATABASE_ERROR',
                status: 500,
                previous: $e
            );
        } catch (Throwable $e) {
            throw new ApiException(
                message: 'An unexpected error occurred while processing KPI data.',
                errorCode: 'INTERNAL_SERVER_ERROR',
                status: 500,
                previous: $e
            );
        }
    }

    /**
     * Number of the user's products per category, for the doughnut chart.
     * @param int $userId Owner whose products are counted.
     * @return array<int, array{categoryId: int, categoryName: string, total_products: int}> One entry per category with the user's product count (0 if none).
     * @throws ApiException when the categories or their product counts cannot be retrieved.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function getCountOfProductsFromCategories(int $userId): array
    {
        try {
            $categories = $this->categoryService->getAll();
            $categories_and_total = [];
            foreach ($categories as $cat) {
                $categories_and_total[] = [
                    'categoryId'     => $cat->id,
                    'categoryName'   => $cat->name,
                    'total_products' => $cat->products()->where('user_id', $userId)->count(),
                ];
            }
            return $categories_and_total;
        } catch (QueryException | PDOException $e) {
            throw new ApiException(
                message: 'A database error occurred while calculating the number of products for categories.',
                errorCode: 'DATABASE_ERROR',
                status: 500,
                previous: $e
            );
        } catch (Throwable $e) {
            throw new ApiException(
                message: 'An unexpected error occurred while processing the number of products for categories.',
                errorCode: 'INTERNAL_SERVER_ERROR',
                status: 500,
                previous: $e
            );
        }
    }

    /**
     * All-time sales revenue and units of the user's products per category, for the doughnut chart.
     *
     * One entry per category, including categories without sales (0 revenue and units).
     * Sales are attributed to the product's current category, as order items do not
     * snapshot it, and products without a category are not included in any entry.
     * @param int $userId Owner whose sales are aggregated.
     * @return array<int, array{categoryId: int, categoryName: string, total_revenue: string, total_units: int}> One entry per category, ordered by category name.
     * @throws ApiException when the categories or their sales cannot be retrieved.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function getSalesByCategory(int $userId): array
    {
        try {
            // Left joins keep categories without sales; the owner conditions live in the
            // ON clauses so other users' products and orders never join (and never count).
            // Joining the products table directly also counts sales of soft-deleted products.
            $rows = Category::query()
                ->leftJoin('products', function ($join) use ($userId) {
                    $join->on('products.category_id', '=', 'categories.id')
                        ->where('products.user_id', '=', $userId);
                })
                ->leftJoin('orders_items', function ($join) use ($userId) {
                    $join->on('orders_items.product_id', '=', 'products.id')
                        ->whereExists(function ($query) use ($userId) {
                            $query->select('orders.id')
                                ->from('orders')
                                ->whereColumn('orders.id', 'orders_items.order_id')
                                ->where('orders.user_id', '=', $userId);
                        });
                })
                ->select([
                    'categories.id as category_id',
                    'categories.name as category_name',
                ])
                ->selectRaw('COALESCE(SUM(orders_items.quantity * orders_items.unit_price), 0) AS total_revenue')
                ->selectRaw('COALESCE(SUM(orders_items.quantity), 0) AS total_units')
                ->groupBy('categories.id', 'categories.name')
                ->orderBy('categories.name')
                ->orderBy('categories.id')
                ->get();

            return $rows->map(fn ($row) => [
                'categoryId'    => (int) $row->category_id,
                'categoryName'  => $row->category_name,
                'total_revenue' => number_format((float) $row->total_revenue, 2, '.', ''),
                'total_units'   => (int) $row->total_units,
            ])->all();
        } catch (QueryException | PDOException $e) {
            throw new ApiException(
                message: 'A database error occurred while calculating the sales for categories.',
                errorCode: 'DATABASE_ERROR',
                status: 500,
                previous: $e
            );
        } catch (Throwable $e) {
            throw new ApiException(
                message: 'An unexpected error occurred while processing the sales for categories.',
                errorCode: 'INTERNAL_SERVER_ERROR',
                status: 500,
                previous: $e
            );
        }
    }

    /**
     * Returns all the count stats of the user
     *
     * @param User $user Owner whose product counts are requested.
     * @return object Aggregate row containing total, out-of-stock, and low-stock counts.
     * @throws QueryException when the product counts cannot be queried.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    private function productCounters(User $user): object
    {
        return Product::where('user_id', $user->id)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE stock = 0) AS out_of_stock')
            ->selectRaw('COUNT(*) FILTER (WHERE stock > 0 AND stock <= 5) AS low_stock')
            ->first();
    }

    /**
     * Returns the today user's sales
     *
     * @param User $user Owner whose sales are requested.
     * @return object Aggregate row containing today's order count and revenue.
     * @throws QueryException when today's sales cannot be queried.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    private function todaySales(User $user): object
    {
        return Order::where('user_id', $user->id)
            ->whereDate('created_at', today())
            ->selectRaw('COUNT(*) AS orders, COALESCE(SUM(total_price), 0) AS revenue')
            ->first();
    }
}
