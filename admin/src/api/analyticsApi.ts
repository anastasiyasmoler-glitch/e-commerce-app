import { http } from '@/api/http'
import { analyticsPeriodRange } from '@/lib/analytics/period'
import {
  mapAnalyticsSummary,
  type AnalyticsSummary,
  type OrderMetricsPayload,
  type PeriodMeta,
  type SearchMetricsPayload,
  type UserMetricsPayload,
} from '@/lib/analytics/mapAnalyticsSummary'

export type { AnalyticsKpi, AnalyticsSummary } from '@/lib/analytics/mapAnalyticsSummary'
export { analyticsPeriodDays } from '@/lib/analytics/period'

type UserMetricsResponse = {
  data: UserMetricsPayload
  meta: PeriodMeta
}

type OrderMetricsResponse = {
  data: OrderMetricsPayload
  meta: PeriodMeta
}

type SearchMetricsResponse = {
  data: SearchMetricsPayload
  meta: PeriodMeta
}

export async function fetchUserMetrics(from: string, to: string): Promise<UserMetricsResponse> {
  const { data } = await http.get<UserMetricsResponse>('/api/analytics/users', {
    params: { from, to },
  })
  return data
}

export async function fetchOrderMetrics(from: string, to: string): Promise<OrderMetricsResponse> {
  const { data } = await http.get<OrderMetricsResponse>('/api/analytics/orders', {
    params: { from, to },
  })
  return data
}

export async function fetchSearchMetrics(from: string, to: string): Promise<SearchMetricsResponse> {
  const { data } = await http.get<SearchMetricsResponse>('/api/analytics/search', {
    params: { from, to },
  })
  return data
}

export async function fetchAnalyticsSummary(periodDays: number): Promise<AnalyticsSummary> {
  const { from, to } = analyticsPeriodRange(periodDays)
  const [users, orders, search] = await Promise.all([
    fetchUserMetrics(from, to),
    fetchOrderMetrics(from, to),
    fetchSearchMetrics(from, to),
  ])

  return mapAnalyticsSummary(users, orders, search)
}