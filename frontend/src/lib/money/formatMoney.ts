type FormatMoneyOptions = {
  minimumFractionDigits?: number
  maximumFractionDigits?: number
}

export function formatMoney(
  cents: number,
  currency = 'USD',
  options?: FormatMoneyOptions,
): string {
  const amount = cents / 100
  const resolvedCurrency = currency || 'USD'

  try {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: resolvedCurrency,
      minimumFractionDigits: options?.minimumFractionDigits,
      maximumFractionDigits: options?.maximumFractionDigits,
    }).format(amount)
  } catch {
    const fractionDigits = options?.maximumFractionDigits ?? 2
    return `${amount.toFixed(fractionDigits)} ${resolvedCurrency}`
  }
}