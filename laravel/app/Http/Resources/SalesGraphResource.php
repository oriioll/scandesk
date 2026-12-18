<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expose the day and the sales revenue and orders of it.
 * @author Oriol Plazas
 * @since 1.0.0
 */
class SalesGraphResource extends JsonResource
{
    /**
     * Transform the sales stats of the day into the response array.
     * @param Request $request Request used to resolve the resource.
     * @return array<string, mixed> Array with date, total_revenue and total_orders.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->resource['date'],
            'total_revenue' => $this->resource['total_revenue'],
            'total_orders' => $this->resource['total_orders'],
        ];
    }
}
