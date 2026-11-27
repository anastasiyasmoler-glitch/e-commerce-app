import { describe, expect, it } from 'vitest'
import { canCancelOrder, ORDER_CANCELLABLE_STATUSES } from '@/lib/order/orderTimeline'

describe('canCancelOrder', () => {
  it('allows cancel only for pre-payment statuses', () => {
    for (const status of ORDER_CANCELLABLE_STATUSES) {
      expect(canCancelOrder(status)).toBe(true)
    }
  })

  it('denies cancel after payment or fulfillment', () => {
    for (const status of ['paid', 'confirmed', 'shipped', 'completed', 'payment_failed', 'cancelled']) {
      expect(canCancelOrder(status)).toBe(false)
    }
  })
})