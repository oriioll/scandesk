/**
 * Interface that shows the format of an API response of the stats for the sales graph
 *
 * @property date - Day of the sales, in Y-m-d format
 * @property total_revenue - Revenue of the day, as a decimal string
 * @property total_orders - Number of orders of the day
 * @author Oriol Plazas
 * @since 1.0.0
 */
export interface SalesGraph {
  date: string;
  total_revenue: string;
  total_orders: number;
}
