import { useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { createOrder, getOrder, orderKeys } from '@/api/orderApi'
import { apiErrorMessage } from '@/api/http'
import { useCart } from '@/lib/cart/CartContext'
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

  useEffect(() => {
    if (payOrderId !== null || typeof sessionStorage === 'undefined') {
      return
    }

    const readStoredOrderId = (key: string): number | null => {
      const stored = sessionStorage.getItem(key)
      const parsed = stored !== null ? Number(stored) : Number.NaN
      return Number.isFinite(parsed) && parsed > 0 ? parsed : null
    }

    const fromFingerprint = readStoredOrderId(pendingOrderStorageKey)
    if (fromFingerprint !== null) {
      setPayOrderId(fromFingerprint)
      return
    }

    for (let i = 0; i < sessionStorage.length; i += 1) {
      const key = sessionStorage.key(i)
      if (key?.startsWith('checkout-pending-order:')) {
        const orderId = readStoredOrderId(key)
        if (orderId !== null) {
          setPayOrderId(orderId)
          return
        }
      }
    }
  }, [cartFingerprint, payOrderId, pendingOrderStorageKey])

  const orderQuery = useQuery({
    queryKey: orderKeys.detail(payOrderId ?? 0),
    queryFn: () => getOrder(payOrderId as number),
    enabled: payOrderId !== null,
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
      cart.clear()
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
    payOrderId,
    paymentCanceled,
    dismissPaymentNotice,
    startCheckout,
  }
}
