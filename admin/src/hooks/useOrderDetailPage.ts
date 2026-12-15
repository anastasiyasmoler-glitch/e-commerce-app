import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useMemo } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { apiErrorMessage } from '@/api/http'
import { adminKeys } from '@/api/adminApi'
import {
  cancelOrder,
  completeOrder,
  getOrder,
  orderKeys,
  shipOrder,
} from '@/api/orderApi'
import { useMe } from '@/hooks/useMe'
import { isOrderCancellableStatus } from '@/lib/order/cancellableStatuses'
import { formatOrderDate, formatOrderMoney, orderStatusLabel } from '@/lib/order/formatOrderRow'
import { paths } from '@/paths'

export function useOrderDetailPage() {
  const navigate = useNavigate()
  const params = useParams()
  const queryClient = useQueryClient()
  const me = useMe()

  const orderId = Number(params.orderId)
  const invalidId = !Number.isFinite(orderId) || orderId < 1
  const isAdmin = Boolean(me.data?.roles.includes('admin'))

  const query = useQuery({
    queryKey: orderKeys.detail(orderId),
    queryFn: () => getOrder(orderId),
    enabled: !invalidId,
  })

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: adminKeys.orders })
    await queryClient.invalidateQueries({ queryKey: orderKeys.detail(orderId) })
  }

  const ship = useMutation({
    mutationFn: () => shipOrder(orderId),
    onSuccess: invalidate,
  })

  const complete = useMutation({
    mutationFn: () => completeOrder(orderId),
    onSuccess: invalidate,
  })

  const cancel = useMutation({
    mutationFn: (reason?: string) => cancelOrder(orderId, reason),
    onSuccess: invalidate,
  })

  const order = query.data

  const summary = useMemo(() => {
    if (!order) {
      return null
    }

    return {
      statusLabel: orderStatusLabel(order.status),
      total: formatOrderMoney(order.total_cents, order.currency),
      date: formatOrderDate(order.created_at),
      customer: order.user_email?.trim() || `User ${order.user_id}`,
    }
  }, [order])

  const canShip = isAdmin && order?.status === 'confirmed'
  const canComplete = isAdmin && order?.status === 'shipped'
  const canCancel = isAdmin && order !== undefined && isOrderCancellableStatus(order.status)

  const actionError =
    ship.error ?? complete.error ?? cancel.error
      ? apiErrorMessage(ship.error ?? complete.error ?? cancel.error)
      : null

  const busy = ship.isPending || complete.isPending || cancel.isPending

  return {
    invalidId,
    query,
    order,
    summary,
    isAdmin,
    canShip,
    canComplete,
    canCancel,
    ship,
    complete,
    cancel,
    actionError,
    busy,
    backPath: paths.orders,
    goBack: () => navigate(paths.orders),
  }
}