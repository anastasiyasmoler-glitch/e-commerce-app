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

export function formatOrderMoney(cents: number, currency: string): string {
  return formatMoney(cents, currency)
}
