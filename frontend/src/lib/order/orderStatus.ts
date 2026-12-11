import { formatMoney } from '@/lib/money/formatMoney'

const STATUS_LABELS: Record<string, string> = {
  created: 'Created',
  stock_reserved: 'Stock reserved',
  payment_pending: 'Payment pending',
  paid: 'Paid',
  confirmed: 'Confirmed',
  shipped: 'Shipped',
  completed: 'Completed',
  cancelled: 'Cancelled',
  payment_failed: 'Payment failed',
}

export function orderStatusLabel(status: string): string {
  return STATUS_LABELS[status] ?? status
}

/** Softer copy on order confirmation (avoids duplicating the pay CTA). */
export function orderConfirmationStatusLabel(
  status: string,
  returnedFromStripe: boolean,
): string {
  if (status === 'payment_pending') {
    return returnedFromStripe ? 'Confirming payment' : 'Awaiting payment'
  }

  return orderStatusLabel(status)
}

export function formatOrderMoney(cents: number, currency: string): string {
  return formatMoney(cents, currency)
}
