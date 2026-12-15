import { describe, expect, it } from 'vitest'
import { formatMoney } from '@/lib/money/formatMoney'

describe('formatMoney', () => {
  it('formats USD cents with Intl', () => {
    expect(formatMoney(1999, 'USD')).toMatch(/\$19\.99/)
  })

  it('falls back when currency code is invalid', () => {
    expect(formatMoney(100, 'NOT_A_CURRENCY')).toContain('NOT_A_CURRENCY')
  })
})
