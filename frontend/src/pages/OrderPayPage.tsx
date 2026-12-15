import { Link } from 'react-router-dom'
import { CheckoutSteps } from '@/components/checkout/CheckoutSteps'
import { CheckoutPaymentPanel } from '@/components/checkout/CheckoutPaymentPanel'
import { Button } from '@/components/ui/button'
import { Container } from '@/components/ui/container'
import { PageLoading } from '@/components/ui/loading-screen'
import { useOrderPayPage } from '@/hooks/useOrderPayPage'
import { paths } from '@/paths'
import { apiErrorMessage } from '@/api/http'

export function OrderPayPage() {
  const detail = useOrderPayPage()

  if (detail.needsAuth) {
    return (
      <Container className="py-16 text-center">
        <p className="text-muted">Sign in to pay for this order.</p>
      </Container>
    )
  }

  if (detail.invalidId) {
    return (
      <Container className="py-16 text-center">
        <p className="text-muted">Invalid order.</p>
        <Button asChild variant="link" className="mt-4">
          <Link to={paths.orders}>Back to orders</Link>
        </Button>
      </Container>
    )
  }

  if (detail.query.isLoading || detail.preparingPayment) {
    return (
      <Container className="py-16 text-center">
        <PageLoading />
        {detail.preparingPayment ? (
          <p className="mt-4 text-[13px] text-muted" role="status">
            Preparing secure payment…
          </p>
        ) : null}
      </Container>
    )
  }

  if (detail.query.isError || !detail.order) {
    return (
      <Container className="py-16 text-center">
        <p className="text-danger">
          {detail.query.isError ? apiErrorMessage(detail.query.error) : 'Order not found.'}
        </p>
        <Button asChild variant="link" className="mt-4">
          <Link to={paths.orders}>Back to orders</Link>
        </Button>
      </Container>
    )
  }

  const order = detail.order

  if (order.status !== 'payment_pending') {
    return <PageLoading />
  }

  if (detail.orderId === null) {
    return <PageLoading />
  }

  return (
    <Container className="py-8 pb-16 max-w-lg">
      <CheckoutSteps active="payment" />
      <Button asChild variant="link" className="mb-4 mt-6 h-auto p-0">
        <Link to={paths.checkout}>← Back to checkout</Link>
      </Button>
      <h1 className="mb-6 font-display text-[28px] font-medium">Pay for order #{order.id}</h1>
      <CheckoutPaymentPanel orderId={detail.orderId} />
    </Container>
  )
}