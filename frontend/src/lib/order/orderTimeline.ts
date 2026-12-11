export type OrderTimelineStepId =
  | 'created'
  | 'stock_reserved'
  | 'payment_pending'
  | 'paid'
  | 'confirmed'
  | 'shipped'
  | 'completed'

export type OrderTimelineStep = {
  id: OrderTimelineStepId
  title: string
  description: string
}

export const ORDER_TIMELINE_STEPS: OrderTimelineStep[] = [
  { id: 'created', title: 'Order created', description: 'We received your order' },
  { id: 'stock_reserved', title: 'Stock reserved', description: 'Items are reserved for you' },
  { id: 'payment_pending', title: 'Card payment', description: 'Pay to finish checkout' },
  { id: 'paid', title: 'Paid', description: 'Payment confirmed by Stripe' },
  { id: 'confirmed', title: 'Confirmed', description: 'Confirmation email sent' },
  { id: 'shipped', title: 'Shipped', description: 'Your order is on its way' },
  { id: 'completed', title: 'Completed', description: 'Order delivered' },
]

/** Matches Order CancelOrderService::CANCELLABLE_STATUSES (SAGA-3). */
export const ORDER_CANCELLABLE_STATUSES = [
  'created',
  'stock_reserved',
  'payment_pending',
] as const

export type OrderCancellableStatus = (typeof ORDER_CANCELLABLE_STATUSES)[number]

const STATUS_INDEX: Record<string, number> = {
  created: 0,
  stock_reserved: 1,
  payment_pending: 2,
  paid: 3,
  confirmed: 4,
  shipped: 5,
  completed: 6,
}

const STOCK_FAILURE_REASONS = new Set(['out_of_stock', 'insufficient_stock', 'stock_reservation_failed'])

export type TimelineStepState = 'done' | 'current' | 'todo' | 'failed'

function timelineFailureStepIndex(status: string): number {
  if (status === 'payment_failed') {
    return STATUS_INDEX.payment_pending
  }

  return STATUS_INDEX.stock_reserved
}

export function orderTimelineProgress(status: string): {
  steps: Array<OrderTimelineStep & { state: TimelineStepState }>
  isFailure: boolean
} {
  if (status === 'payment_failed' || status === 'cancelled') {
    const failedAt = timelineFailureStepIndex(status)

    return {
      isFailure: true,
      steps: ORDER_TIMELINE_STEPS.map((step, stepIndex) => {
        if (stepIndex < failedAt) {
          return { ...step, state: 'done' as const }
        }
        if (stepIndex === failedAt) {
          return { ...step, state: 'failed' as const }
        }
        return { ...step, state: 'todo' as const }
      }),
    }
  }

  const index = STATUS_INDEX[status] ?? 0

  return {
    isFailure: false,
    steps: ORDER_TIMELINE_STEPS.map((step, stepIndex) => {
      if (stepIndex < index) {
        return { ...step, state: 'done' as const }
      }
      if (stepIndex === index) {
        return { ...step, state: 'current' as const }
      }
      return { ...step, state: 'todo' as const }
    }),
  }
}

export function orderConfirmationBanner(
  status: string,
  options?: { returnedFromStripe?: boolean; cancelReason?: string | null },
): {
  tone: 'ok' | 'pending' | 'bad'
  title: string
  body: string
} {
  if (status === 'payment_failed') {
    return {
      tone: 'bad',
      title: 'Payment setup failed',
      body: 'This order could not start checkout with Stripe. Try again or contact support if the problem continues.',
    }
  }

  if (status === 'cancelled') {
    const reason = options?.cancelReason?.trim() ?? ''

    if (reason !== '' && STOCK_FAILURE_REASONS.has(reason)) {
      return {
        tone: 'bad',
        title: 'This order was cancelled',
        body: 'An item is out of stock. You were not charged.',
      }
    }

    return {
      tone: 'bad',
      title: 'This order was cancelled',
      body: 'This order will not be fulfilled. If payment did not complete, you were not charged.',
    }
  }

  if (status === 'confirmed' || status === 'shipped' || status === 'completed') {
    return {
      tone: 'ok',
      title: 'Thank you. Your order is confirmed',
      body: 'We sent a confirmation email with the details below.',
    }
  }

  if (status === 'paid') {
    return {
      tone: 'ok',
      title: 'Payment received',
      body: 'We are confirming your order. This usually takes a few seconds.',
    }
  }

  if (status === 'payment_pending') {
    if (options?.returnedFromStripe) {
      return {
        tone: 'pending',
        title: 'Payment received — confirming',
        body: 'We are waiting for Stripe to confirm your payment. This page will update automatically.',
      }
    }

    return {
      tone: 'pending',
      title: 'Your order is being prepared',
      body: 'We are reserving stock and setting up payment.',
    }
  }

  if (status === 'created' || status === 'stock_reserved') {
    return {
      tone: 'pending',
      title: 'Your order is being prepared',
      body: 'We are reserving stock and setting up payment. This page will update automatically.',
    }
  }

  return {
    tone: 'pending' as const,
    title: 'Thank you. Your order is being processed',
    body: 'We will email you when it is confirmed.',
  }
}

export function canCancelOrder(status: string): boolean {
  return (ORDER_CANCELLABLE_STATUSES as readonly string[]).includes(status)
}

/** Copy for cancel UI — aligns with backend (before payment, not before ship). */
export function orderCancelHelperText(): string {
  return 'You can cancel before payment is completed.'
}