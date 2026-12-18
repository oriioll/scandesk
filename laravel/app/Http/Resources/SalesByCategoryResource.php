<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expose the category and the all-time sales revenue and units of it.
 * @author Oriol Plazas
 * @since 1.0.0
 */
class SalesByCategoryResource extends JsonResource
{
    /**
     * Transform the sales stats of categories into the response array.
     * @param Request $request Request used to resolve the resource.
     * @return array<string, mixed> Array with categoryId, categoryName, total_revenue and total_units.
     * @author Oriol Plazas
     * @since 1.0.0
     */
    public function toArray(Request $request): array
    {
        return [
            'categoryId' => $this->resource['categoryId'],
            'categoryName' => $this->resource['categoryName'],
            'total_revenue' => $this->resource['total_revenue'],
            'total_units' => $this->resource['total_units'],
        ];
    }
}
