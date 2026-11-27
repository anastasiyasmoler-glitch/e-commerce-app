import { Link } from 'react-router-dom'
import { apiErrorMessage } from '@/api/http'
import { useOrderDetailPage } from '@/hooks/useOrderDetailPage'
import { PageHeader } from '@/components/ui/page-header'
import { Skeleton } from '@/components/ui/skeleton'
import { StatusBadge } from '@/components/ui/status-badge'
import { paths } from '@/paths'

export function OrderDetailPage() {
  const page = useOrderDetailPage()

  if (page.invalidId) {
    return (
      <>
        <PageHeader title="Order" />
        <p className="muted">Invalid order id.</p>
        <Link to={paths.orders}>Back to orders</Link>
      </>
    )
  }

  if (page.query.isError) {
    return (
      <>
        <PageHeader title="Order" />
        <p className="muted">{apiErrorMessage(page.query.error)}</p>
        <Link to={paths.orders}>Back to orders</Link>
      </>
    )
  }

  if (page.query.isPending || !page.order || !page.summary) {
    return (
      <>
        <PageHeader title="Order" />
        <Skeleton className="h-40 w-full" />
      </>
    )
  }

  const order = page.order
  const summary = page.summary

  return (
    <>
      <PageHeader
        title={`Order #${order.id}`}
        actions={
          <Link to={paths.orders} className="btn btn-ghost">
            Back to list
          </Link>
        }
      />
      {page.actionError ? (
        <p className="muted" style={{ padding: '0 0 var(--space-4)' }} role="alert">
          {page.actionError}
        </p>
      ) : null}
      <div className="card" style={{ marginBottom: 'var(--space-6)' }}>
        <div style={{ display: 'flex', gap: 'var(--space-4)', flexWrap: 'wrap', alignItems: 'center' }}>
          <StatusBadge label={summary.statusLabel} />
          <span className="muted">{summary.customer}</span>
          <span className="muted">{summary.date}</span>
          <b>{summary.total}</b>
        </div>
        {page.isAdmin ? (
          <div style={{ display: 'flex', gap: 'var(--space-3)', marginTop: 'var(--space-4)' }}>
            {page.canShip ? (
              <button
                type="button"
                className="btn"
                disabled={page.busy}
                onClick={() => page.ship.mutate()}
              >
                Mark shipped
              </button>
            ) : null}
            {page.canComplete ? (
              <button
                type="button"
                className="btn"
                disabled={page.busy}
                onClick={() => page.complete.mutate()}
              >
                Mark completed
              </button>
            ) : null}
            {page.canCancel ? (
              <button
                type="button"
                className="btn btn-ghost"
                disabled={page.busy}
                onClick={() => page.cancel.mutate('Cancelled by admin')}
              >
                Cancel order
              </button>
            ) : null}
          </div>
        ) : null}
      </div>
      <div className="table-container">
        <table className="data-table">
          <thead>
            <tr>
              <th>Product</th>
              <th>SKU</th>
              <th>Qty</th>
              <th>Unit price</th>
              <th>Line total</th>
            </tr>
          </thead>
          <tbody>
            {order.items.map((item) => (
              <tr key={`${item.product_id}-${item.store_id}`}>
                <td>{item.product_name}</td>
                <td>{item.sku ?? '—'}</td>
                <td>{item.quantity}</td>
                <td>{(item.price_cents / 100).toFixed(2)} {order.currency}</td>
                <td>
                  <b>{((item.price_cents * item.quantity) / 100).toFixed(2)} {order.currency}</b>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  )
}