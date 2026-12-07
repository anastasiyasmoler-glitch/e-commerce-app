export function formatMoney(cents: number, currency = 'USD'): string {
  const amount = cents / 100

  try {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: currency || 'USD',
    }).format(amount)
  } catch {
    return `${amount.toFixed(2)} ${currency}`
  }
}