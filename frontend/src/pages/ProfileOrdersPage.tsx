import { Loader2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { OrderStatusBadge } from '@/components/order/OrderStatusBadge'
import { useOrdersPage } from '@/hooks/useOrdersPage'
import { formatDateTime } from '@/lib/datetime/formatDateTime'
import { formatOrderMoney } from '@/lib/order/orderStatus'
import { orderPath } from '@/paths'
import { apiErrorMessage } from '@/api/http'
import { cn } from '@/lib/utils'

function OrderListSkeleton() {
  return (
    <ul className="divide-y divide-line rounded-[12px] border border-line" aria-hidden>
      {[1, 2, 3].map((row) => (
        <li key={row} className="flex flex-wrap items-center justify-between gap-4 p-4">
          <div className="space-y-2">
            <div className="h-4 w-24 animate-pulse rounded bg-line" />
            <div className="h-3 w-36 animate-pulse rounded bg-line" />
          </div>
          <div className="flex items-center gap-4">
            <div className="h-6 w-20 animate-pulse rounded bg-line" />
            <div className="h-4 w-16 animate-pulse rounded bg-line" />
          </div>
        </li>
      ))}
    </ul>
  )
}

export function ProfileOrdersPage() {
  const orders = useOrdersPage()
  const initialLoading =
    orders.query.isLoading || (orders.query.isPending && orders.orders.length === 0)
  const pageRefetching = orders.query.isFetching && !initialLoading

  return (
    <div>
      <h2 className="mb-6 font-display text-[28px] font-medium tracking-[-0.02em]">My orders</h2>

      {initialLoading ? (
        <div role="status" aria-live="polite" aria-label="Loading orders">
          <OrderListSkeleton />
        </div>
      ) : orders.query.isError ? (
        <p className="text-danger">{apiErrorMessage(orders.query.error)}</p>
      ) : orders.orders.length === 0 ? (
        <p className="text-muted">You have not placed any orders yet.</p>
      ) : (
        <ul
          className={cn(
            'divide-y divide-line rounded-[12px] border border-line transition-opacity',
            pageRefetching && 'opacity-80',
          )}
        >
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
            disabled={orders.page <= 1 || pageRefetching}
            onClick={() => orders.setPage(orders.page - 1)}
          >
            Previous
          </Button>
          <span className="flex items-center gap-2 text-[13px] text-muted">
            {pageRefetching ? (
              <Loader2 className="size-4 animate-spin text-brand" aria-hidden />
            ) : null}
            Page {orders.meta.current_page} of {orders.meta.last_page}
          </span>
          <Button
            type="button"
            variant="outline"
            disabled={orders.page >= orders.meta.last_page || pageRefetching}
            onClick={() => orders.setPage(orders.page + 1)}
          >
            Next
          </Button>
        </div>
      ) : null}
    </div>
  )
}