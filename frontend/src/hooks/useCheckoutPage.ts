import { useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useMemo } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import toast from 'react-hot-toast'
import { createOrder, getOrder, orderKeys } from '@/api/orderApi'
import { apiErrorMessage } from '@/api/http'
import {
  getOrCreateCheckoutIdempotencyKey,
  rotateCheckoutIdempotencyKey,
} from '@/lib/cart/checkoutIdempotencyKey'
import {
  clearPendingPayOrderStorage,
  readPendingPayOrderId,
} from '@/lib/cart/readPendingPayOrderId'
import { useCart } from '@/lib/cart/useCart'
import { useProfile } from '@/hooks/useProfile'
import { useSession } from '@/hooks/useSession'
import { orderPayPath } from '@/paths'

export function useCheckoutPage() {
  const cart = useCart()
  const session = useSession()
  const profile = useProfile()
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()

  const cartFingerprint = useMemo(
    () =>
      cart.lines
        .map((line) => `${line.productId}:${line.quantity}`)
        .sort()
        .join('|'),
    [cart.lines],
  )

  const checkoutIdempotencyKey = useMemo(
    () =>
      getOrCreateCheckoutIdempotencyKey(
        cartFingerprint,
        typeof sessionStorage === 'undefined' ? null : sessionStorage,
      ),
    [cartFingerprint],
  )

  const storedPayOrderId = useMemo(
    () => readPendingPayOrderId(cartFingerprint),
    [cartFingerprint],
  )

  const pendingOrderQuery = useQuery({
    queryKey: orderKeys.detail(storedPayOrderId ?? 0),
    queryFn: () => getOrder(storedPayOrderId as number),
    enabled: storedPayOrderId !== null,
  })

  const pendingOrderAwaitingPayment =
    storedPayOrderId !== null &&
    pendingOrderQuery.isSuccess &&
    pendingOrderQuery.data.status === 'payment_pending'

  const resumingCheckout = storedPayOrderId !== null && pendingOrderQuery.isPending

  useEffect(() => {
    if (storedPayOrderId === null || !pendingOrderQuery.isFetched) {
      return
    }
    if (
      pendingOrderQuery.isError ||
      (pendingOrderQuery.isSuccess && pendingOrderQuery.data.status !== 'payment_pending')
    ) {
      clearPendingPayOrderStorage(cartFingerprint, storedPayOrderId)
    }
  }, [
    cartFingerprint,
    pendingOrderQuery.data,
    pendingOrderQuery.isError,
    pendingOrderQuery.isFetched,
    pendingOrderQuery.isSuccess,
    storedPayOrderId,
  ])

  const lineItems = useMemo(
    () =>
      cart.lines.map((line) => ({
        product_id: line.productId,
        quantity: line.quantity,
      })),
    [cart.lines],
  )

  const isOrderReplayBlockingCheckout = (status: string): boolean =>
    status === 'cancelled' ||
    status === 'payment_failed' ||
    status === 'completed' ||
    status === 'confirmed' ||
    status === 'shipped' ||
    status === 'paid'

  const placeOrder = useMutation({
    mutationFn: async () => {
      const storage =
        typeof sessionStorage === 'undefined' ? null : sessionStorage

      let idempotencyKey = checkoutIdempotencyKey
      let order = await createOrder(lineItems, idempotencyKey)

      if (isOrderReplayBlockingCheckout(order.status)) {
        idempotencyKey = rotateCheckoutIdempotencyKey(cartFingerprint, storage)
        order = await createOrder(lineItems, idempotencyKey)
      }

      if (isOrderReplayBlockingCheckout(order.status)) {
        throw new Error(
          'This checkout session is tied to an order that cannot be paid. Refresh the page and try again.',
        )
      }

      return order.id
    },
    onSuccess: (orderId) => {
      if (typeof sessionStorage !== 'undefined') {
        sessionStorage.setItem(`checkout-pending-order:${cartFingerprint}`, String(orderId))
      }
      navigate(orderPayPath(orderId))
    },
    onError: (error) => {
      clearPendingPayOrderStorage(cartFingerprint)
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
    if (pendingOrderAwaitingPayment && storedPayOrderId !== null) {
      navigate(orderPayPath(storedPayOrderId))
      return
    }
    placeOrder.reset()
    placeOrder.mutate()
  }

  const paymentCanceled = searchParams.get('payment_canceled') === '1'

  return {
    lines: cart.lines,
    itemCount: cart.itemCount,
    needsAuth,
    canCheckout,
    profile: profile.data,
    profilePending: profile.isPending,
    isBusy,
    checkoutError,
    pendingOrderId: pendingOrderAwaitingPayment ? storedPayOrderId : null,
    resumingCheckout,
    paymentCanceled,
    dismissPaymentNotice,
    startCheckout,
  }
}