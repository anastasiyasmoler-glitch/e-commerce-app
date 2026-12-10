import { analyticsPeriodLabel } from '@/lib/analytics/period'
import { formatMoney } from '@/lib/money/formatMoney'

export type AnalyticsKpi = {
  label: string
  value: string
  caption: string
  trend?: { text: string; up: boolean }
}

export type AnalyticsDonutSegment = {
  key: string
  label: string
  value: number
  percent: number
  color: string
  dash: string
  offset: number
}

export type AnalyticsSummary = {
  periodLabel: string
  kpis: AnalyticsKpi[]
  userGrowth: { points: string; area: string }
  funnel: { label: string; value: string; width: number; bad?: boolean }[]
  revenue: { key: string; day: string; value: string; height: number }[]
  ordersDaily: { pointsCreated: string; pointsPaid: string; areaCreated: string; hasData: boolean }
  aovByDay: { key: string; day: string; value: string; height: number }[]
  orderStatusDonut: { segments: AnalyticsDonutSegment[]; total: number }
  searchQueryBars: { term: string; count: number; width: number }[]
  searchHealth: { withResults: number; zeroResults: number; withResultsPct: number; zeroResultsPct: number }
  popularSearches: { term: string; count: string }[]
  emptySearches: { term: string; count: string }[]
}

export type PeriodMeta = { from: string; to: string }

export type UserMetricsPayload = {
  total: number
  by_day: { date: string; count: number }[]
}

export type OrderMetricsPayload = {
  created: number
  paid: number
  shipped: number
  completed: number
  cancelled: number
  conversion_rate: number | null
  completion_rate: number | null
  revenue_cents: number
  average_order_value_cents: number | null
  currency: string | null
  revenue_by_day: { date: string; revenue_cents: number }[]
  orders_by_day: { date: string; created: number; paid: number }[]
}

export type SearchMetricsPayload = {
  total: number
  top_queries: { query: string; count: number }[]
  zero_result_total: number
  zero_result_queries: { query: string; count: number }[]
}

const numberFmt = new Intl.NumberFormat('en-US')


type LineChartSeries = { points: string; area: string }

function buildLineChartFromCounts(
  byDay: { date: string; count: number }[],
  valueKey: 'count' = 'count',
): LineChartSeries {
  return buildDualLineChart(
    byDay.map((row) => ({ date: row.date, primary: row[valueKey] })),
    [],
  ).primary
}

function buildDualLineChart(
  primaryRows: { date: string; primary: number }[],
  secondaryRows: { date: string; secondary: number }[],
): { primary: LineChartSeries; secondary: string } {
  const width = 560
  const height = 200
  const padding = 10

  const dates = [
    ...new Set([
      ...primaryRows.map((row) => row.date),
      ...secondaryRows.map((row) => row.date),
    ]),
  ].sort()

  if (dates.length === 0) {
    const baseline = `${padding},${height} ${width - padding},${height}`
    const empty = { points: baseline, area: `${baseline} ${width - padding},${height + padding} ${padding},${height + padding}` }
    return { primary: empty, secondary: baseline }
  }

  const primaryByDate = new Map(primaryRows.map((row) => [row.date, row.primary]))
  const secondaryByDate = new Map(secondaryRows.map((row) => [row.date, row.secondary]))
  const max = Math.max(
    ...dates.map((date) => primaryByDate.get(date) ?? 0),
    ...dates.map((date) => secondaryByDate.get(date) ?? 0),
    1,
  )
  const step = dates.length > 1 ? (width - padding * 2) / (dates.length - 1) : 0

  const primaryCoords = dates.map((date, index) => {
    const x = padding + step * index
    const y = height - padding - ((primaryByDate.get(date) ?? 0) / max) * (height - padding * 2)
    return { x, y }
  })
  const secondaryCoords = dates.map((date, index) => {
    const x = padding + step * index
    const y = height - padding - ((secondaryByDate.get(date) ?? 0) / max) * (height - padding * 2)
    return { x, y }
  })

  const primaryPoints = primaryCoords.map(({ x, y }) => `${x.toFixed(1)},${y.toFixed(1)}`).join(' ')
  const secondaryPoints = secondaryCoords.map(({ x, y }) => `${x.toFixed(1)},${y.toFixed(1)}`).join(' ')
  const primaryArea = `${primaryPoints} ${primaryCoords[primaryCoords.length - 1].x.toFixed(1)},${height} ${primaryCoords[0].x.toFixed(1)},${height}`

  return { primary: { points: primaryPoints, area: primaryArea }, secondary: secondaryPoints }
}

function buildLineChart(byDay: { date: string; count: number }[]): LineChartSeries {
  return buildLineChartFromCounts(byDay)
}

const ORDER_STATUS_COLORS = {
  paid: 'var(--brand)',
  shipped: '#6b8f71',
  completed: '#2f6fed',
  cancelled: 'var(--danger)',
} as const

function buildOrderStatusDonut(o: OrderMetricsPayload): AnalyticsSummary['orderStatusDonut'] {
  const slices = [
    { key: 'paid', label: 'Paid', value: o.paid, color: ORDER_STATUS_COLORS.paid },
    { key: 'shipped', label: 'Shipped', value: o.shipped, color: ORDER_STATUS_COLORS.shipped },
    { key: 'completed', label: 'Completed', value: o.completed, color: ORDER_STATUS_COLORS.completed },
    { key: 'cancelled', label: 'Cancelled', value: o.cancelled, color: ORDER_STATUS_COLORS.cancelled },
  ].filter((slice) => slice.value > 0)

  const total = slices.reduce((sum, slice) => sum + slice.value, 0)
  if (total === 0) {
    return { segments: [], total: 0 }
  }

  const circumference = 2 * Math.PI * 42
  let offset = 0

  const segments = slices.map((slice) => {
    const percent = (slice.value / total) * 100
    const dash = `${(percent / 100) * circumference} ${circumference}`
    const segment = {
      ...slice,
      percent: Math.round(percent),
      dash,
      offset,
    }
    offset -= (percent / 100) * circumference
    return segment
  })

  return { segments, total }
}

function buildSearchQueryBars(rows: SearchMetricsPayload['top_queries']): AnalyticsSummary['searchQueryBars'] {
  if (rows.length === 0) {
    return []
  }

  const max = Math.max(...rows.map((row) => row.count), 1)
  return rows.slice(0, 8).map((row) => ({
    term: row.query,
    count: row.count,
    width: Math.max(6, Math.round((row.count / max) * 100)),
  }))
}

function buildSearchHealth(s: SearchMetricsPayload): AnalyticsSummary['searchHealth'] {
  const zeroResults = s.zero_result_total
  const withResults = Math.max(0, s.total - zeroResults)
  const total = Math.max(withResults + zeroResults, 1)

  return {
    withResults,
    zeroResults,
    withResultsPct: Math.round((withResults / total) * 100),
    zeroResultsPct: Math.round((zeroResults / total) * 100),
  }
}

function buildAovByDay(
  revenueByDay: { date: string; revenue_cents: number }[],
  ordersByDay: OrderMetricsPayload['orders_by_day'],
  currency: string | null,
): AnalyticsSummary['aovByDay'] {
  const paidByDate = new Map(ordersByDay.map((row) => [row.date, row.paid]))
  const rows = revenueByDay
    .map((row) => {
      const paid = paidByDate.get(row.date) ?? 0
      if (paid <= 0) {
        return null
      }
      return {
        date: row.date,
        aovCents: Math.round(row.revenue_cents / paid),
      }
    })
    .filter((row): row is { date: string; aovCents: number } => row !== null)

  if (rows.length === 0) {
    return []
  }

  const max = Math.max(...rows.map((row) => row.aovCents), 1)

  return rows.map((row) => ({
    key: row.date,
    day: new Date(`${row.date}T12:00:00`).toLocaleDateString('en-US', { weekday: 'short' }),
    value: formatMoney(row.aovCents, currency ?? 'USD', { maximumFractionDigits: 0 }),
    height: Math.max(8, Math.round((row.aovCents / max) * 100)),
  }))
}

function buildRevenueBars(
  rows: { date: string; revenue_cents: number }[],
  currency: string | null,
): AnalyticsSummary['revenue'] {
  if (rows.length === 0) {
    return []
  }

  const max = Math.max(...rows.map((row) => row.revenue_cents), 1)

  return rows.map((row) => {
    const day = new Date(`${row.date}T12:00:00`).toLocaleDateString('en-US', { weekday: 'short' })
    return {
      key: row.date,
      day,
      value: formatMoney(row.revenue_cents, currency ?? 'USD', { maximumFractionDigits: 0 }),
      height: Math.max(8, Math.round((row.revenue_cents / max) * 100)),
    }
  })
}

export function mapAnalyticsSummary(
  users: { data: UserMetricsPayload; meta: PeriodMeta },
  orders: { data: OrderMetricsPayload; meta: PeriodMeta },
  search: { data: SearchMetricsPayload },
): AnalyticsSummary {
  const { data: u, meta } = users
  const { data: o } = orders
  const { data: s } = search

  const paidPct = o.created > 0 ? Math.round((o.paid / o.created) * 100) : 0
  const shippedPct = o.created > 0 ? Math.round((o.shipped / o.created) * 100) : 0
  const completedPct = o.created > 0 ? Math.round((o.completed / o.created) * 100) : 0
  const cancelledPct = o.created > 0 ? Math.round((o.cancelled / o.created) * 100) : 0
  const conversionPct = o.conversion_rate != null ? (o.conversion_rate * 100).toFixed(1) : null
  const ordersByDay = o.orders_by_day ?? []
  const ordersDualLine = buildDualLineChart(
    ordersByDay.map((row) => ({ date: row.date, primary: row.created })),
    ordersByDay.map((row) => ({ date: row.date, secondary: row.paid })),
  )

  return {
    periodLabel: analyticsPeriodLabel(meta.from, meta.to),
    kpis: [
      {
        label: 'Revenue',
        value: formatMoney(o.revenue_cents, o.currency ?? 'USD', { maximumFractionDigits: 0 }),
        caption: 'Paid orders in selected period',
      },
      {
        label: 'Orders (paid)',
        value: numberFmt.format(o.paid),
        caption: `${numberFmt.format(o.created)} created in period`,
        trend:
          o.created > 0
            ? {
                text: `${paidPct}% reached paid`,
                up: o.paid >= o.cancelled,
              }
            : undefined,
      },
      {
        label: 'New users',
        value: numberFmt.format(u.total),
        caption: 'Registrations in selected period',
      },
      {
        label: 'Average order value',
        value: o.average_order_value_cents != null
          ? formatMoney(o.average_order_value_cents, o.currency ?? 'USD', { maximumFractionDigits: 0 })
          : '—',
        caption: o.average_order_value_cents != null ? 'Among paid orders in period' : 'No paid orders in period',
        trend:
          conversionPct !== null
            ? {
                text: `${conversionPct}% paid / created`,
                up: (o.conversion_rate ?? 0) >= 0.5,
              }
            : undefined,
      },
    ],
    userGrowth: buildLineChart(u.by_day),
    ordersDaily: {
      pointsCreated: ordersDualLine.primary.points,
      pointsPaid: ordersDualLine.secondary,
      areaCreated: ordersDualLine.primary.area,
      hasData: ordersByDay.some((row) => row.created > 0 || row.paid > 0),
    },
    aovByDay: buildAovByDay(o.revenue_by_day, ordersByDay, o.currency),
    funnel: [
      { label: 'Created', value: `${numberFmt.format(o.created)} · 100%`, width: 100 },
      { label: 'Paid', value: `${numberFmt.format(o.paid)} · ${paidPct}%`, width: Math.max(paidPct, 4) },
      { label: 'Shipped', value: `${numberFmt.format(o.shipped)} · ${shippedPct}%`, width: Math.max(shippedPct, 4) },
      { label: 'Completed', value: `${numberFmt.format(o.completed)} · ${completedPct}%`, width: Math.max(completedPct, 4) },
      {
        label: 'Cancelled',
        value: `${numberFmt.format(o.cancelled)} · ${cancelledPct}%`,
        width: Math.max(cancelledPct, 4),
        bad: true,
      },
    ],
    revenue: buildRevenueBars(o.revenue_by_day, o.currency),
    orderStatusDonut: buildOrderStatusDonut(o),
    searchQueryBars: buildSearchQueryBars(s.top_queries),
    searchHealth: buildSearchHealth(s),
    popularSearches: s.top_queries.map((row) => ({
      term: row.query,
      count: numberFmt.format(row.count),
    })),
    emptySearches: s.zero_result_queries.map((row) => ({
      term: row.query,
      count: `${numberFmt.format(row.count)} searches`,
    })),
  }
}