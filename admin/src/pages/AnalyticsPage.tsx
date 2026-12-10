import { TrendingDown, TrendingUp } from 'lucide-react'
import { apiErrorMessage } from '@/api/http'
import { useAnalyticsPage } from '@/hooks/useAnalyticsPage'
import { Notice } from '@/components/ui/notice'
import { PageHeader } from '@/components/ui/page-header'
import { Skeleton } from '@/components/ui/skeleton'

export function AnalyticsPage() {
  const { period, setPeriod, analytics, data, periodOptions } = useAnalyticsPage()

  return (
    <>
      <PageHeader
        title="Analytics"
        subtitle={data?.periodLabel}
        actions={
          <select
            className="select"
            aria-label="Period"
            value={period}
            onChange={(event) => setPeriod(event.target.value)}
          >
            {periodOptions.map((item) => (
              <option key={item}>{item}</option>
            ))}
          </select>
        }
      />
      {analytics.isError ? <Notice tone="danger">{apiErrorMessage(analytics.error)}</Notice> : null}
      <div className="kpi-grid">
        {analytics.isPending
          ? Array.from({ length: 4 }, (_, index) => (
              <div className="kpi-card" key={index}>
                <Skeleton className="h-4 w-1/2" />
                <Skeleton className="mt-3 h-8 w-3/4" />
                <Skeleton className="mt-3 h-4 w-1/3" />
              </div>
            ))
          : null}
        {!analytics.isPending &&
          (data?.kpis ?? []).map((kpi) => (
          <div className="kpi-card" key={kpi.label}>
            <div className="kpi-label">{kpi.label}</div>
            <div className="kpi-value">{kpi.value}</div>
            {kpi.trend ? (
              <div className={`kpi-delta ${kpi.trend.up ? 'up' : 'down'}`}>
                {kpi.trend.up ? <TrendingUp size={14} aria-hidden /> : <TrendingDown size={14} aria-hidden />}
                {kpi.trend.text}
              </div>
            ) : null}
            <div className="muted" style={{ marginTop: 'var(--space-2)', fontSize: '0.875rem' }}>
              {kpi.caption}
            </div>
          </div>
        ))}
      </div>
      <div className="chart-grid">
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">User growth</div>
              <div className="chart-sub">Registrations per week</div>
            </div>
          </div>
          {analytics.isPending ? (
            <Skeleton className="mt-4 h-[210px] w-full" />
          ) : (
            <svg
              className="line-chart"
              viewBox="0 0 560 210"
              preserveAspectRatio="none"
              role="img"
              aria-label="Registrations over time"
            >
              <polygon points={data?.userGrowth.area} fill="var(--brand-soft)" />
              <polyline
                points={data?.userGrowth.points}
                fill="none"
                stroke="var(--brand)"
                strokeWidth="2.5"
                strokeLinejoin="round"
                strokeLinecap="round"
              />
            </svg>
          )}
        </div>
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Order funnel</div>
              <div className="chart-sub">created → paid → completed / cancelled</div>
            </div>
          </div>
          {analytics.isPending ? (
            <div className="mt-4 grid gap-3">
              {Array.from({ length: 4 }, (_, index) => (
                <Skeleton className="h-8 w-full" key={index} />
              ))}
            </div>
          ) : null}
          {!analytics.isPending &&
            (data?.funnel ?? []).map((step) => (
            <div className="funnel-step" key={step.label}>
              <div className="funnel-top">
                <span>{step.label}</span>
                <b>{step.value}</b>
              </div>
              <div className={`funnel-track${step.bad ? ' bad' : ''}`}>
                <i style={{ width: `${step.width}%` }}></i>
              </div>
            </div>
          ))}
        </div>
      </div>
      <div className="chart-grid even">
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Daily orders</div>
              <div className="chart-sub">Created vs paid by day</div>
            </div>
            <div className="line-legend" aria-hidden>
              <span className="line-legend-created">Created</span>
              <span className="line-legend-paid">Paid</span>
            </div>
          </div>
          {analytics.isPending ? (
            <Skeleton className="mt-4 h-[210px] w-full" />
          ) : !data?.ordersDaily.hasData ? (
            <p className="muted" style={{ marginTop: 'var(--space-4)' }}>
              No orders in this period.
            </p>
          ) : (
            <svg
              className="line-chart"
              viewBox="0 0 560 210"
              preserveAspectRatio="none"
              role="img"
              aria-label="Orders created and paid over time"
            >
              <polygon points={data?.ordersDaily.areaCreated} fill="var(--brand-soft)" />
              <polyline
                points={data?.ordersDaily.pointsCreated}
                fill="none"
                stroke="var(--brand)"
                strokeWidth="2.5"
                strokeLinejoin="round"
                strokeLinecap="round"
              />
              <polyline
                points={data?.ordersDaily.pointsPaid}
                fill="none"
                stroke="var(--accent)"
                strokeWidth="2.5"
                strokeLinejoin="round"
                strokeLinecap="round"
                strokeDasharray="6 4"
              />
            </svg>
          )}
        </div>
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Average order value</div>
              <div className="chart-sub">By day (paid orders only)</div>
            </div>
          </div>
          <div className="bar-chart">
            {analytics.isPending
              ? Array.from({ length: 7 }, (_, index) => (
                  <div className="bar-chart-item" key={index}>
                    <Skeleton className="h-24 w-full" />
                  </div>
                ))
              : null}
            {!analytics.isPending && (data?.aovByDay.length ?? 0) === 0 ? (
              <p className="muted" style={{ marginTop: 'var(--space-4)' }}>
                No paid orders with revenue in this period.
              </p>
            ) : null}
            {!analytics.isPending &&
              (data?.aovByDay ?? []).map((bar) => (
                <div className="bar-chart-item" key={bar.key}>
                  <span className="bar-chart-value">{bar.value}</span>
                  <div className="bar-chart-bar bar-chart-bar-accent" style={{ height: `${bar.height}%` }} />
                  <span>{bar.day}</span>
                </div>
              ))}
          </div>
        </div>
      </div>
      <div className="chart-grid even">
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Order status mix</div>
              <div className="chart-sub">Share among paid, shipped, completed, cancelled</div>
            </div>
          </div>
          {analytics.isPending ? (
            <Skeleton className="mx-auto mt-6 h-[200px] w-[200px] rounded-full" />
          ) : (data?.orderStatusDonut.segments.length ?? 0) === 0 ? (
            <p className="muted" style={{ marginTop: 'var(--space-4)' }}>
              No order activity in this period.
            </p>
          ) : (
            <div className="donut-wrap">
              <svg className="donut-chart" viewBox="0 0 120 120" role="img" aria-label="Order status distribution">
                <circle className="donut-track" cx="60" cy="60" r="42" />
                {data?.orderStatusDonut.segments.map((segment) => (
                  <circle
                    key={segment.key}
                    className="donut-segment"
                    cx="60"
                    cy="60"
                    r="42"
                    stroke={segment.color}
                    strokeDasharray={segment.dash}
                    strokeDashoffset={segment.offset}
                  />
                ))}
                <text x="60" y="56" textAnchor="middle" className="donut-center-label">
                  {data?.orderStatusDonut.total}
                </text>
                <text x="60" y="72" textAnchor="middle" className="donut-center-sub">
                  orders
                </text>
              </svg>
              <div className="donut-legend">
                {data?.orderStatusDonut.segments.map((segment) => (
                  <div key={segment.key}>
                    <i style={{ background: segment.color }} aria-hidden />
                    <span>
                      {segment.label} · {segment.percent}%
                    </span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Search result health</div>
              <div className="chart-sub">Queries with results vs zero-result</div>
            </div>
          </div>
          {analytics.isPending ? (
            <Skeleton className="mt-4 h-10 w-full" />
          ) : (
            <>
              <div className="stacked-bar" aria-hidden>
                <span style={{ width: `${data?.searchHealth.withResultsPct ?? 0}%` }} className="stacked-ok" />
                <span style={{ width: `${data?.searchHealth.zeroResultsPct ?? 0}%` }} className="stacked-miss" />
              </div>
              <div className="stacked-labels">
                <span>
                  With results <b>{data?.searchHealth.withResults}</b> ({data?.searchHealth.withResultsPct}%)
                </span>
                <span>
                  Zero results <b>{data?.searchHealth.zeroResults}</b> ({data?.searchHealth.zeroResultsPct}%)
                </span>
              </div>
              <div className="chart-title" style={{ marginTop: 'var(--space-5)' }}>
                Top queries (volume)
              </div>
              <div className="h-bar-list">
                {(data?.searchQueryBars ?? []).map((row) => (
                  <div className="h-bar-row" key={row.term}>
                    <span className="h-bar-label">{row.term}</span>
                    <div className="h-bar-track">
                      <i style={{ width: `${row.width}%` }} />
                    </div>
                    <b>{row.count}</b>
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      </div>
      <div className="chart-grid even">
        <div className="chart-card">
          <div className="chart-header">
            <div>
              <div className="chart-title">Revenue</div>
              <div className="chart-sub">By day</div>
            </div>
          </div>
          <div className="bar-chart">
            {analytics.isPending
              ? Array.from({ length: 7 }, (_, index) => (
                  <div className="bar-chart-item" key={index}>
                    <Skeleton className="h-24 w-full" />
                  </div>
                ))
              : null}
            {!analytics.isPending &&
              (data?.revenue ?? []).map((bar) => (
              <div className="bar-chart-item" key={bar.key}>
                <span className="bar-chart-value">{bar.value}</span>
                <div className="bar-chart-bar" style={{ height: `${bar.height}%` }}></div>
                <span>{bar.day}</span>
              </div>
            ))}
          </div>
        </div>
        <div className="chart-card">
          <div className="chart-title">Popular searches</div>
          {analytics.isPending ? (
            <div className="grid gap-3" style={{ margin: 'var(--space-3) 0 var(--space-6)' }}>
              {Array.from({ length: 5 }, (_, index) => (
                <Skeleton className="h-6 w-full" key={index} />
              ))}
            </div>
          ) : (
            <>
              <div className="ranklist" style={{ margin: 'var(--space-3) 0 var(--space-6)' }}>
                {(data?.popularSearches ?? []).map((item) => (
                  <div key={item.term}>
                    <span>{item.term}</span>
                    <b>{item.count}</b>
                  </div>
                ))}
              </div>
              <div className="chart-title">Searches with no results</div>
              <div className="ranklist" style={{ marginTop: 'var(--space-3)' }}>
                {(data?.emptySearches ?? []).map((item) => (
                  <div key={item.term}>
                    <span>{item.term}</span>
                    <small>{item.count}</small>
                  </div>
                ))}
              </div>
            </>
          )}
        </div>
      </div>
    </>
  )
}
