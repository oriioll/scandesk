import {
  Component,
  ChangeDetectionStrategy,
  OnInit,
  signal,
  computed,
  input,
} from '@angular/core';
import { ChartData, ChartOptions, Plugin } from 'chart.js';
import { BaseChartDirective } from 'ng2-charts';
import { DashboardService } from '../../../services/dashboard.service';
import { categoryPalette, chartTheme, themeVersion } from '../../../util/chart-theme';

const EUR = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' });

/** One category row of the chart, before zero-value sales rows are filtered out. */
interface CategoryRow {
  name: string;
  /** Slice value: product count for 'products', revenue for 'sales'. */
  value: number;
  /** Units behind the slice: product count for 'products', units sold for 'sales'. */
  units: number;
  /** Position in the full alphabetical category list, so colors match across charts. */
  colorIndex: number;
}

/**
 * Displays product counts or all-time sales revenue by category in a doughnut chart.
 * @author Oriol Plazas
 * @since 1.0.0
 */
@Component({
  selector: 'app-doughnut-chart',
  templateUrl: './doughnut-chart.component.html',
  styleUrls: ['./doughnut-chart.component.css'],
  standalone: true,
  changeDetection: ChangeDetectionStrategy.Eager,
  imports: [BaseChartDirective],
})
export class DoughnutChartComponent implements OnInit {
  // ---- Inputs -----------------------------------------------------------------------------------
  /** Which breakdown to show: products per category or sales revenue per category. */
  public variant = input<'products' | 'sales'>('products');

  // ---- Injected dependencies --------------------------------------------------------------------
  /**
   * Create the component with its dashboard data service.
   * @param dashboardService - Provides the category statistics.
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
  public loaded = signal(false);
  private version = themeVersion();
  private theme = computed(() => {
    this.version();
    return chartTheme();
  });
  private rows = signal<CategoryRow[]>([]);

  /** Rows actually drawn: sales categories without revenue are left out of the chart. */
  private visibleRows = computed(() =>
    this.variant() === 'sales' ? this.rows().filter((r) => r.value > 0) : this.rows(),
  );

  // ---- Headings ---------------------------------------------------------------------------------
  public title = computed(() =>
    this.variant() === 'sales' ? 'Sales by category' : 'Products by category',
  );
  public subtitle = computed(() =>
    this.variant() === 'sales' ? 'All-time revenue' : 'Current catalog',
  );
  public emptyTitle = computed(() =>
    this.variant() === 'sales' ? 'No sales yet' : 'No products yet',
  );
  public emptyText = computed(() =>
    this.variant() === 'sales'
      ? 'Your sales by category will appear here once you make your first sale.'
      : 'Your products by category will appear here once you add your first product.',
  );
  public ariaLabel = computed(
    () => `${this.title()} chart. ${this.subtitle()}: ${this.centerText()}.`,
  );

  /** Total shown in the center of the doughnut, formatted for the variant. */
  private centerText(): string {
    return this.variant() === 'sales' ? EUR.format(this.total()) : String(this.total());
  }

  // ---- Chart configuration ----------------------------------------------------------------------
  /**
   * Configure the doughnut chart's layout, legend, and theme-aware tooltips.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public options = computed<ChartOptions<'doughnut'>>(() => {
    const t = this.theme();
    return {
      // Let the canvas size follow its container rather than a fixed aspect ratio.
      responsive: true,
      maintainAspectRatio: false,
      // Keep enough room in the center for the total plugin.
      cutout: '60%',
      plugins: {
        legend: {
          position: 'bottom',
          // Use point markers and theme colors to match the chart presentation.
          labels: {
            color: t.text,
            font: { family: t.font, size: 13 },
            usePointStyle: true,
            pointStyle: 'circle',
            padding: 16,
          },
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
            label: (item) => this.tooltipLabel(item.dataIndex),
          },
        },
      },
    };
  });

  /**
   * Build the tooltip line for a slice: amount, share of the total and units.
   * @param index - Index of the slice within the visible rows.
   * @returns Formatted tooltip text.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  private tooltipLabel(index: number): string {
    const row = this.visibleRows()[index];
    if (!row) {
      return '';
    }
    const total = this.total();
    const pct = total > 0 ? ((row.value / total) * 100).toFixed(1) : '0.0';
    const units = `${row.units} ${row.units === 1 ? 'unit' : 'units'}`;
    return this.variant() === 'sales'
      ? `${EUR.format(row.value)} (${pct}%) · ${units}`
      : `${units} (${pct}%)`;
  }

  /**
   * Build Chart.js labels and dataset values from the loaded category totals.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public chartData = computed<ChartData<'doughnut'>>(() => {
    // Track theme changes so the chart recomputes when its category palette changes.
    this.version();
    const rows = this.visibleRows();
    // Colors are assigned over the full category list, before filtering, so the
    // same category keeps the same color in the products and sales charts.
    const palette = categoryPalette(this.rows().length);
    return {
      // Keep each label, value, and color at the same category index.
      labels: rows.map((r) => r.name),
      datasets: [
        {
          data: rows.map((r) => r.value),
          backgroundColor: rows.map((r) => palette[r.colorIndex]),
          borderWidth: 0,
          spacing: 2,
          borderRadius: 4,
          hoverOffset: 6,
        },
      ],
    };
  });

  /**
   * Draw the total and its caption in the chart's center.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  public centerPlugins: Plugin<'doughnut'>[] = [
    {
      id: 'centerText',
      afterDraw: (chart) => {
        const t = this.theme();
        const { ctx, chartArea } = chart;
        // Use the plot area, not the full canvas, because the legend takes up space.
        const x = (chartArea.left + chartArea.right) / 2;
        const y = (chartArea.top + chartArea.bottom) / 2;
        const text = this.centerText();
        // Shrink the total (a formatted amount can be long) so it always fits
        // inside the doughnut hole, whose diameter is the cutout share of the chart.
        const holeWidth =
          Math.min(chartArea.right - chartArea.left, chartArea.bottom - chartArea.top) * 0.54;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = `800 40px ${t.heading}`;
        const textWidth = ctx.measureText(text).width;
        const fontSize = Math.max(13, Math.floor(40 * Math.min(1, holeWidth / textWidth)));
        ctx.fillStyle = t.text;
        ctx.font = `800 ${fontSize}px ${t.heading}`;
        ctx.fillText(text, x, y - 8);
        ctx.fillStyle = t.muted;
        ctx.font = `500 14px ${t.font}`;
        ctx.fillText(
          this.variant() === 'sales' ? 'revenue' : 'products',
          x,
          y + Math.max(18, fontSize * 0.55),
        );
        ctx.restore();
      },
    },
  ];

  // ---- Public chart API -------------------------------------------------------------------------
  public doughnutChartType = 'doughnut' as const;

  // ---- Data loading (API calls) -----------------------------------------------------------------
  /**
   * Loads the stats for the doughnut chart variant.
   * @author Oriol Plazas
   * @since 1.0.0
   */
  private loadStats() {
    if (this.variant() === 'sales') {
      this.dashboardService.getSalesByCategory().subscribe({
        next: (data) => {
          const sorted = [...data].sort((a, b) =>
            a.categoryName.localeCompare(b.categoryName, 'es', { sensitivity: 'base' }),
          );
          const rows = sorted.map((c, i) => ({
            name: c.categoryName,
            // Revenue comes as a decimal string; convert it for the chart.
            value: Number(c.total_revenue),
            units: c.total_units,
            colorIndex: i,
          }));
          this.total.set(rows.reduce((sum, r) => sum + r.value, 0));
          this.rows.set(rows);
          this.loaded.set(true);
        },
        error: () => {
          this.error.set(true);
        },
      });
    } else {
      this.dashboardService.getDoughnutGraphStats().subscribe({
        next: (data) => {
          const sorted = [...data].sort((a, b) =>
            a.categoryName.localeCompare(b.categoryName, 'es', { sensitivity: 'base' }),
          );
          const rows = sorted.map((c, i) => ({
            name: c.categoryName,
            value: c.total_products,
            units: c.total_products,
            colorIndex: i,
          }));
          this.total.set(rows.reduce((sum, r) => sum + r.value, 0));
          this.rows.set(rows);
          this.loaded.set(true);
        },
        error: () => {
          this.error.set(true);
        },
      });
    }
  }
}
