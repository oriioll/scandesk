/**
 * Interface that shows the format of an API response of the all-time sales stats per category
 *
 * @property categoryId - Id of the category
 * @property categoryName - Name of the category
 * @property total_revenue - All-time sales revenue for the category, as a decimal string
 * @property total_units - All-time units sold for the category
 * @author Oriol Plazas
 * @since 1.0.0
 */
export interface SalesByCategory {
  categoryId: number;
  categoryName: string;
  total_revenue: string;
  total_units: number;
}
