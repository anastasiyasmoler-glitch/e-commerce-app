import { useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { orderConfirmationPath } from '@/paths'
import { useOrderDetailPage } from '@/hooks/useOrderDetailPage'

const PRE_PAY_STATUSES = new Set(['created', 'stock_reserved'])

export function useOrderPayPage() {
  const detail = useOrderDetailPage()
  const navigate = useNavigate()

  useEffect(() => {
    const order = detail.order
    if (order === undefined || detail.orderId === null) {
      return
    }

    if (PRE_PAY_STATUSES.has(order.status)) {
      return
    }

    if (order.status !== 'payment_pending') {
      navigate(orderConfirmationPath(detail.orderId), { replace: true })
    }
  }, [detail.order, detail.orderId, navigate])

  const preparingPayment =
    detail.order !== undefined && PRE_PAY_STATUSES.has(detail.order.status)

  return {
    ...detail,
    preparingPayment,
  }
}