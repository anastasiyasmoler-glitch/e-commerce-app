import { useMutation, useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { createOrder, getOrder, orderKeys } from '@/api/orderApi'
import { apiErrorMessage } from '@/api/http'
import { readPendingPayOrderId } from '@/lib/cart/readPendingPayOrderId'
import { useCart } from '@/lib/cart/useCart'
import { waitForOrderStatus } from '@/lib/order/waitForOrderStatus'
import { useProfile } from '@/hooks/useProfile'
import { useSession } from '@/hooks/useSession'

export function useCheckoutPage() {
  const cart = useCart()
  const session = useSession()
  const profile = useProfile()
  const [searchParams, setSearchParams] = useSearchParams()
  const [payOrderId, setPayOrderId] = useState<number | null>(null)

  const cartFingerprint = useMemo(
    () =>
      cart.lines
        .map((line) => `${line.productId}:${line.quantity}`)
        .sort()
        .join('|'),
    [cart.lines],
  )

  const checkoutIdempotencyKey = useMemo(() => {
    const storageKey = `checkout-idempotency:${cartFingerprint}`

    if (typeof sessionStorage === 'undefined') {
      return crypto.randomUUID()
    }

    const existing = sessionStorage.getItem(storageKey)

    if (existing !== null && existing !== '') {
      return existing
    }

    const created = crypto.randomUUID()
    sessionStorage.setItem(storageKey, created)

    return created
  }, [cartFingerprint])

  const pendingOrderStorageKey = `checkout-pending-order:${cartFingerprint}`

  const storedPayOrderId = useMemo(
    () => readPendingPayOrderId(cartFingerprint),
    [cartFingerprint],
  )

  const activePayOrderId = payOrderId ?? storedPayOrderId

  const orderQuery = useQuery({
    queryKey: orderKeys.detail(activePayOrderId ?? 0),
    queryFn: () => getOrder(activePayOrderId as number),
    enabled: activePayOrderId !== null,
  })

  const placeOrder = useMutation({
    mutationFn: async () => {
      const idempotencyKey = checkoutIdempotencyKey
      const order = await createOrder(
        cart.lines.map((line) => ({
          product_id: line.productId,
          quantity: line.quantity,
        })),
        idempotencyKey,
      )

      const waited = await waitForOrderStatus(order.id, ['payment_pending'])

      if (waited.status !== 'payment_pending') {
        if (waited.status === 'payment_failed') {
          throw new Error(
            'Payment could not be set up. Check STRIPE_SECRET in order/.env and restart the order stack.',
          )
        }
        throw new Error(`Order cannot be paid (status: ${waited.status}).`)
      }

      return order.id
    },
    onSuccess: (orderId) => {
      setPayOrderId(orderId)
      if (typeof sessionStorage !== 'undefined') {
        sessionStorage.setItem(pendingOrderStorageKey, String(orderId))
        sessionStorage.setItem(`checkout-pending-order:#${orderId}`, String(orderId))
      }
    },
    onError: (error) => {
      toast.error(apiErrorMessage(error))
    },
  })

  const needsAuth = session.isFetched && session.data === false
  const canCheckout = session.data === true && cart.lines.length > 0
  const isBusy = placeOrder.isPending
  const checkoutError = placeOrder.isError ? apiErrorMessage(placeOrder.error) : null

  const dismissPaymentNotice = () => {
    const next = new URLSearchParams(searchParams)
    next.delete('payment_canceled')
    setSearchParams(next, { replace: true })
  }

  const startCheckout = () => {
    placeOrder.reset()
    if (typeof sessionStorage !== 'undefined') {
      sessionStorage.removeItem(pendingOrderStorageKey)
    }
    setPayOrderId(null)
    placeOrder.mutate()
  }

  const paymentCanceled = searchParams.get('payment_canceled') === '1'

  const payOrder = orderQuery.data

  return {
    lines: cart.lines,
    itemCount: cart.itemCount,
    payOrder,
    payOrderTotalCents: payOrder?.total_cents,
    payOrderCurrency: payOrder?.currency,
    needsAuth,
    canCheckout,
    profile: profile.data,
    profilePending: profile.isPending,
    isBusy,
    checkoutError,
    payOrderId: activePayOrderId,
    paymentCanceled,
    dismissPaymentNotice,
    startCheckout,
  }
}
