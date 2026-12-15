import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { cancelOrder, getOrder, orderKeys } from '@/api/orderApi'
import { apiErrorMessage } from '@/api/http'
import { canCancelOrder } from '@/lib/order/orderTimeline'
import { useSession } from '@/hooks/useSession'

export function useOrderDetailPage() {
  const { id } = useParams()
  const orderId = Number(id)
  const validId = Number.isFinite(orderId) && orderId > 0
  const session = useSession()
  const queryClient = useQueryClient()

  const query = useQuery({
    queryKey: orderKeys.detail(validId ? orderId : 0),
    queryFn: () => getOrder(orderId),
    enabled: session.data === true && validId,
    refetchInterval: (q) => {
      const status = q.state.data?.status
      if (
        status === 'created' ||
        status === 'stock_reserved' ||
        status === 'payment_pending' ||
        status === 'paid'
      ) {
        return 2000
      }
      return false
    },
  })

  const cancel = useMutation({
    mutationFn: () => cancelOrder(orderId),
    onSuccess: (order) => {
      queryClient.setQueryData(orderKeys.detail(orderId), order)
      toast.success('Order cancelled.')
    },
    onError: (error) => {
      toast.error(apiErrorMessage(error))
    },
  })

  const order = query.data

  return {
    orderId: validId ? orderId : null,
    query,
    order,
    needsAuth: session.isFetched && session.data === false,
    invalidId: !validId,
    awaitingPayment: order?.status === 'payment_pending',
    canCancel: order ? canCancelOrder(order.status) : false,
    cancel,
  }
}