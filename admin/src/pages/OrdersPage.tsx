import { ChevronLeft, ChevronRight, Eye } from 'lucide-react'
import { Link } from 'react-router-dom'
import { apiErrorMessage } from '@/api/http'
import { useOrdersPage } from '@/hooks/useOrdersPage'
import { PageHeader } from '@/components/ui/page-header'
import { Skeleton } from '@/components/ui/skeleton'
import { StatusBadge } from '@/components/ui/status-badge'
import { paths } from '@/paths'

export function OrdersPage() {
  const ordersPage = useOrdersPage()
  const meta = ordersPage.meta
  const currentPage = meta?.current_page ?? ordersPage.page
  const lastPage = meta?.last_page ?? 1
  const total = meta?.total ?? ordersPage.rows.length

  return (
    <>
      <PageHeader
        title="Orders"
        actions={
          <select
            className="select"
            aria-label="Status"
            value={ordersPage.status}
            onChange={(event) => ordersPage.setStatus(event.target.value)}
          >
            {ordersPage.statusOptions.map((item) => (
              <option key={item.value} value={item.value}>
                {item.label}
              </option>
            ))}
          </select>
        }
      />
      {ordersPage.orders.isError ? (
        <p className="muted" style={{ padding: 'var(--space-6) 0' }}>
          {apiErrorMessage(ordersPage.orders.error)}
        </p>
      ) : null}
      <div className="table-container">
        <table className="data-table">
          <thead>
            <tr>
              <th>Order</th>
              <th>Customer</th>
              <th>Date</th>
              <th>Total</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            {ordersPage.orders.isPending
              ? Array.from({ length: 8 }, (_, index) => (
                  <tr key={index}>
                    <td colSpan={6}>
                      <Skeleton className="h-6 w-full" />
                    </td>
                  </tr>
                ))
              : null}
            {!ordersPage.orders.isPending && !ordersPage.orders.isError && ordersPage.rows.length === 0 ? (
              <tr>
                <td colSpan={6} className="muted">
                  No orders found.
                </td>
              </tr>
            ) : null}
            {ordersPage.rows.map((order) => (
              <tr key={order.id}>
                <td>
                  <b>{order.id}</b>
                </td>
                <td>{order.customer}</td>
                <td>{order.date}</td>
                <td>
                  <b>{order.total}</b>
                </td>
                <td>
                  <StatusBadge label={order.status} />
                </td>
                <td>
                  <Link
                    to={paths.orderDetail(order.numericId)}
                    className="table-action"
                    aria-label={`View order ${order.id}`}
                  >
                    <Eye size={14} aria-hidden />
                    View
                  </Link>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        <div className="table-footer">
          <span>
            {total} order{total === 1 ? '' : 's'} total
          </span>
          <nav className="pagination" aria-label="Pagination">
            <button
              type="button"
              className="table-action"
              aria-label="Previous page"
              disabled={currentPage <= 1 || ordersPage.orders.isPending}
              onClick={() => ordersPage.setPage((value) => Math.max(1, value - 1))}
            >
              <ChevronLeft size={16} aria-hidden />
            </button>
            <span>
              Page {currentPage} of {lastPage}
            </span>
            <button
              type="button"
              className="table-action"
              aria-label="Next page"
              disabled={currentPage >= lastPage || ordersPage.orders.isPending}
              onClick={() => ordersPage.setPage((value) => value + 1)}
            >
              <ChevronRight size={16} aria-hidden />
            </button>
          </nav>
        </div>
      </div>
    </>
  )
}