import { Link } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { PageLoading } from '@/components/ui/loading-screen'
import { OrderStatusBadge } from '@/components/order/OrderStatusBadge'
import { useOrdersPage } from '@/hooks/useOrdersPage'
import { formatDateTime } from '@/lib/datetime/formatDateTime'
import { formatOrderMoney } from '@/lib/order/orderStatus'
import { orderPath } from '@/paths'
import { apiErrorMessage } from '@/api/http'

export function ProfileOrdersPage() {
  const orders = useOrdersPage()

  if (orders.query.isLoading) {
    return <PageLoading label="Loading orders…" />
  }

  if (orders.query.isError) {
    return <p className="text-danger">{apiErrorMessage(orders.query.error)}</p>
  }

  return (
    <div>
      <h2 className="mb-6 font-display text-[28px] font-medium">My orders</h2>

      {orders.orders.length === 0 ? (
        <p className="text-muted">You have not placed any orders yet.</p>
      ) : (
        <ul className="divide-y divide-line rounded-[12px] border border-line">
          {orders.orders.map((order) => (
            <li key={order.id}>
              <Link
                to={orderPath(order.id)}
                className="flex flex-wrap items-center justify-between gap-4 p-4 transition-colors hover:bg-subtle/80"
              >
                <div>
                  <p className="font-medium text-ink">Order #{order.id}</p>
                  <p className="text-[13px] text-muted">
                    {order.created_at ? formatDateTime(order.created_at) : '—'}
                  </p>
                </div>
                <div className="flex items-center gap-4">
                  <OrderStatusBadge status={order.status} />
                  <span className="font-semibold">
                    {formatOrderMoney(order.total_cents, order.currency)}
                  </span>
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}

      {orders.meta && orders.meta.last_page > 1 ? (
        <div className="mt-6 flex items-center justify-center gap-4">
          <Button
            type="button"
            variant="outline"
            disabled={orders.page <= 1}
            onClick={() => orders.setPage(orders.page - 1)}
          >
            Previous
          </Button>
          <span className="text-[13px] text-muted">
            Page {orders.meta.current_page} of {orders.meta.last_page}
          </span>
          <Button
            type="button"
            variant="outline"
            disabled={orders.page >= orders.meta.last_page}
            onClick={() => orders.setPage(orders.page + 1)}
          >
            Next
          </Button>
        </div>
      ) : null}
    </div>
  )
}