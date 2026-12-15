import { formatMoney } from '@/lib/money/formatMoney'

export function formatUsd(cents: number, currency = 'USD'): string {
  return formatMoney(cents, currency)
}