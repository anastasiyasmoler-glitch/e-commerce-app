import { useState } from 'react'
import { useOrders } from '@/hooks/useOrders'
import { ORDER_STATUS_FILTER_OPTIONS } from '@/lib/order/formatOrderRow'

export function useOrdersPage() {
  const [page, setPage] = useState(1)
  const [status, setStatusState] = useState('all')
  const orders = useOrders(page, status)

  const setStatus = (nextStatus: string) => {
    setStatusState(nextStatus)
    setPage(1)
  }

  const rows = orders.data?.rows ?? []

  const meta = orders.data?.meta

  return {
    page,
    setPage,
    status,
    setStatus,
    orders,
    rows,
    meta,
    statusOptions: ORDER_STATUS_FILTER_OPTIONS,
  }
}