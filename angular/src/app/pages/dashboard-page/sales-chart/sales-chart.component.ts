import { Component, ChangeDetectionStrategy, OnInit, signal, computed } from '@angular/core';
import { ChartData, ChartEvent, ChartOptions } from 'chart.js';
import { BaseChartDirective } from 'ng2-charts';
import { DashboardService } from '../../../services/dashboard.service';
import { chartTheme, themeVersion } from '../../../util/chart-theme';

const EUR = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' });
/**
 * Displays the sales revenue of the last 7 days in a bar chart.
 * @author Oriol Plazas
 * @since 1.0.0
 */
@Component({
  selector: 'app-sales-chart',
  templateUrl: './sales-chart.component.html',
  styleUrls: ['./sales-chart.component.css'],
  standalone: true,
  changeDetection: ChangeDetectionStrategy.Eager,
  imports: [BaseChartDirective],
})
export class SalesChartComponent implements OnInit {
  // ---- Injected dependencies --------------------------------------------------------------------
  /**
   * Create the component with its dashboard data service.
   * @param dashboardService - Provides the sales statistics.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  constructor(private dashboardService: DashboardService) {}

  // ---- Component lifecycle ----------------------------------------------------------------------
  /**
   * Load the chart statistics when the component initializes.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  ngOnInit(): void {
    this.loadStats();
  }

  // ---- State (signals) --------------------------------------------------------------------------
  public total = signal(0);
  public error = signal(false);
  private version = themeVersion();
  private theme = computed(() => {
    this.version();
    return chartTheme();
  });
  private rows = signal<{ name: string; total: number; orders: number }[]>([]);

  // ---- Chart configuration ----------------------------------------------------------------------
  /**
   * Configure the bar chart's layout, scales, and theme-aware tooltips.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public options = computed<ChartOptions<'bar'>>(() => {
    const t = this.theme();
    return {
      // Let the canvas size follow its container rather than a fixed aspect ratio.
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        x: {
          // Only the day labels are needed under the bars, without grid lines.
          grid: {
            display: false,
          },
          ticks: {
            color: t.muted,
            font: { family: t.font, size: 12 },
          },
        },
        y: {
          // Revenue always starts at 0, with the amounts in euros.
          beginAtZero: true,
          grid: {
            color: t.border,
          },
          ticks: {
            color: t.muted,
            font: { family: t.font, size: 12 },
            maxTicksLimit: 5,
            callback: (value) => EUR.format(Number(value)),
          },
        },
      },
      plugins: {
        // There is only one series, so the legend is not needed.
        legend: {
          display: false,
        },
        // Keep tooltip contrast aligned with the active application theme.
        tooltip: {
          backgroundColor: t.surface,
          titleColor: t.text,
          bodyColor: t.text,
          titleFont: { family: t.font },
          bodyFont: { family: t.font },
          borderColor: t.border,
          borderWidth: 1,
          callbacks: {
            label: (item) => {
              const row = this.rows()[item.dataIndex];
              const orders = `${row.orders} ${row.orders === 1 ? 'order' : 'orders'}`;
              return `${EUR.format(row.total)} · ${orders}`;
            },
          },
        },
      },
    };
  });

  /**
   * Build Chart.js labels and dataset values from the loaded daily sales.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public chartData = computed<ChartData<'bar'>>(() => {
    // Track theme changes so the chart recomputes when its colors change.
    this.version();
    const t = this.theme();
    const rows = this.rows();
    return {
      // Keep each label, value, and color at the same day index.
      labels: rows.map((r) => r.name),
      datasets: [
        {
          data: rows.map((r) => r.total),
          // Today's bar, the last one, is highlighted with the accent color.
          backgroundColor: rows.map((r, i) => (i === rows.length - 1 ? t.accent : t.primary)),
          borderWidth: 0,
          borderRadius: 4,
          maxBarThickness: 36,
        },
      ],
    };
  });

  // ---- Public chart API -------------------------------------------------------------------------
  public salesChartType = 'bar' as const;

  /**
   * Log the chart event and its active elements.
   * @param event - Chart event.
   * @param active - Active chart elements.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public chartClicked({ event, active }: { event: ChartEvent; active: object[] }): void {
    console.log(event, active);
  }

  /**
   * Log the chart hover event and its active elements.
   * @param event - Chart event.
   * @param active - Active chart elements.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public chartHovered({ event, active }: { event: ChartEvent; active: object[] }): void {
    console.log(event, active);
  }

  // ---- Data loading (API calls) -----------------------------------------------------------------
  /**
   * Loads all the stats for the sales chart
   * @author Oriol Plazas
   * @since 1.0.0
   */
  private loadStats() {
    this.dashboardService.getSalesGraphStats().subscribe({
      next: (data) => {
        this.total.set(data.reduce((sum, d) => sum + Number(d.total_revenue), 0));
        this.rows.set(
          data.map((d) => {
            const [year, month, day] = d.date.split('-').map(Number);
            return {
              name: new Date(year, month - 1, day).toLocaleDateString('en-GB', {
                weekday: 'short',
              }),
              total: Number(d.total_revenue),
              orders: d.total_orders,
            };
          }),
        );
      },
      error: () => {
        this.error.set(true);
      },
    });
  }
}
