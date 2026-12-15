import { Elements, PaymentElement, useElements, useStripe } from '@stripe/react-stripe-js'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Lock } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import toast from 'react-hot-toast'
import { getOrderPaymentCheckout } from '@/api/orderApi'
import { apiErrorMessage } from '@/api/http'
import { Button } from '@/components/ui/button'
import {
  isPaymentAlreadyComplete,
  isPaymentSetupPending,
  PAYMENT_SETUP_RETRY_MS,
  shouldRetryPaymentSetup,
} from '@/lib/order/paymentSetup'
import { getStripePromise } from '@/lib/stripe/stripePromise'
import { orderConfirmationPath } from '@/paths'

type CheckoutPaymentPanelProps = {
  orderId: number
}

function PaymentForm({ orderId }: CheckoutPaymentPanelProps) {
  const stripe = useStripe()
  const elements = useElements()
  const [paymentElementReady, setPaymentElementReady] = useState(false)
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    setPaymentElementReady(false)
  }, [orderId])

  const pay = useMutation({
    mutationFn: async () => {
      if (!stripe || !elements) {
        throw new Error('Stripe is still loading.')
      }
      if (!paymentElementReady) {
        throw new Error('Card form is still loading. Wait a moment and try again.')
      }

      setSubmitting(true)

      const returnUrl = `${window.location.origin}${orderConfirmationPath(orderId)}?from_stripe=1`

      const submitResult = await elements.submit()
      if (submitResult.error) {
        throw new Error(submitResult.error.message ?? 'Please check your card details.')
      }

      const result = await stripe.confirmPayment({
        elements,
        confirmParams: { return_url: returnUrl },
      })

      if (result.error) {
        throw new Error(result.error.message ?? 'Payment failed.')
      }
    },
    onError: (error) => {
      setSubmitting(false)
      toast.error(apiErrorMessage(error))
    },
  })

  const canPay = Boolean(stripe && elements && paymentElementReady && !submitting && !pay.isPending)

  return (
    <>
      {!paymentElementReady ? (
        <p className="mb-3 text-[13px] text-muted" role="status">
          Loading card form…
        </p>
      ) : null}
      <PaymentElement onReady={() => setPaymentElementReady(true)} />
      <Button
        type="button"
        className="mt-6 h-12 w-full rounded-[6px] bg-brand text-[16px] font-semibold text-white hover:bg-brand-dark"
        disabled={!canPay}
        onClick={() => pay.mutate()}
      >
        <Lock aria-hidden className="size-[18px]" />
        {submitting || pay.isPending ? 'Processing…' : 'Pay now'}
      </Button>
    </>
  )
}

export function CheckoutPaymentPanel({ orderId }: CheckoutPaymentPanelProps) {
  const navigate = useNavigate()
  const paymentQuery = useQuery({
    queryKey: ['orders', 'payment', orderId],
    queryFn: () => getOrderPaymentCheckout(orderId),
    retry: (failureCount, error) => shouldRetryPaymentSetup(failureCount, error),
    retryDelay: PAYMENT_SETUP_RETRY_MS,
    refetchOnMount: 'always',
    refetchOnWindowFocus: false,
    staleTime: 60_000,
  })

  const clientSecret = paymentQuery.data?.client_secret
  const publishableKey = paymentQuery.data?.publishable_key

  const stripePromise = useMemo(() => {
    if (!publishableKey) {
      return null
    }
    return getStripePromise(publishableKey)
  }, [publishableKey])

  const awaitingPaymentSetup = paymentQuery.isPending && !paymentQuery.data
  const paymentSetupPending = paymentQuery.isError && isPaymentSetupPending(paymentQuery.error)
  const paymentAlreadyComplete =
    paymentQuery.isError && isPaymentAlreadyComplete(paymentQuery.error)
  const hardError =
    paymentQuery.isError && !paymentSetupPending && !paymentAlreadyComplete

  useEffect(() => {
    if (!paymentAlreadyComplete) {
      return
    }
    navigate(`${orderConfirmationPath(orderId)}?from_stripe=1`, { replace: true })
  }, [paymentAlreadyComplete, navigate, orderId])

  return (
    <section className="checkout-panel">
      <h2 className="checkout-panel-title">Payment</h2>
      {paymentAlreadyComplete ? (
        <p className="text-[13px] text-muted" role="status">
          Payment confirmed. Redirecting…
        </p>
      ) : null}
      {awaitingPaymentSetup || paymentSetupPending ? (
        <p className="text-[13px] text-muted" role="status">
          Setting up secure checkout…
        </p>
      ) : null}
      {hardError ? (
        <p className="text-[13px] text-danger" role="alert">
          {apiErrorMessage(paymentQuery.error)}
        </p>
      ) : null}
      {clientSecret && stripePromise ? (
        <Elements
          key={clientSecret}
          stripe={stripePromise}
          options={{ clientSecret }}
        >
          {import.meta.env.DEV ? (
            <p className="mb-4 text-[13px] text-muted">
              Stripe test mode: card <strong>4242 4242 4242 4242</strong>, any future expiry, any
              CVC.
            </p>
          ) : (
            <p className="mb-4 flex items-center gap-2 text-[13px] text-muted">
              <Lock aria-hidden className="size-4 shrink-0" />
              Card details are processed securely by Stripe.
            </p>
          )}
          <PaymentForm orderId={orderId} />
        </Elements>
      ) : null}
    </section>
  )
}