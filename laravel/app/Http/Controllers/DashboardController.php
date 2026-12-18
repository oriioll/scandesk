<?php

namespace App\Http\Controllers;

use App\Http\Resources\DashboardKpiResource;
use App\Http\Resources\DoughnutGraphResource;
use App\Http\Resources\SalesGraphResource;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Handle dashboard summary endpoints.
 * @author Oriol Plazas
 * @since 1.0.0
 */
class DashboardController extends Controller
{
    /**
     * Create the controller with its dashboard service.
     * @param DashboardService $dashboardService Dashboard KPI calculations.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function __construct(private DashboardService $dashboardService) {}

    /**
     * Return the authenticated user's dashboard KPIs.
     * @param Request $request Authenticated request.
     * @return DashboardKpiResource Dashboard KPI values.
     * @throws \App\Exceptions\ApiException when KPI data cannot be retrieved.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function kpis(Request $request): DashboardKpiResource
    {
        return new DashboardKpiResource(
            $this->dashboardService->getKpis($request->user())
        );
    }

    /**
     * Return the authenticated user's product count per category for the doughnut chart.
     * @param Request $request Authenticated request.
     * @return AnonymousResourceCollection Collection of DoughnutGraphResource, one per category.
     * @throws \App\Exceptions\ApiException when the category stats cannot be retrieved.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function doughnutGraph(Request $request): AnonymousResourceCollection
    {
        return DoughnutGraphResource::collection(
            $this->dashboardService->getCountOfProductsFromCategories($request->user()->id)
        );
    }

    /**
     * Return the authenticated user's sales of the last 7 days for the sales chart.
     * @param Request $request Authenticated request.
     * @return AnonymousResourceCollection Collection of SalesGraphResource, one per day.
     * @throws \App\Exceptions\ApiException when the sales stats cannot be retrieved.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function salesGraph(Request $request): AnonymousResourceCollection
    {
        return SalesGraphResource::collection(
            $this->dashboardService->getSalesGraphStats($request->user()->id)
        );
    }
}
