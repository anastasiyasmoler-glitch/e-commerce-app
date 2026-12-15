import { describe, expect, it, vi, afterEach } from 'vitest'
import { getOrder, type OrderRecord } from '@/api/orderApi'
import { waitForOrderStatus } from '@/lib/order/waitForOrderStatus'

vi.mock('@/api/orderApi', () => ({
  getOrder: vi.fn(),
}))

const getOrderMock = vi.mocked(getOrder)

function orderWithStatus(status: OrderRecord['status']): OrderRecord {
  return {
    id: 1,
    user_id: 1,
    user_email: 'u@example.com',
    status,
    total_cents: 100,
    currency: 'USD',
    created_at: '2026-01-01T00:00:00Z',
    shipping_address: null,
    items: [],
  }
}

describe('waitForOrderStatus', () => {
  afterEach(() => {
    vi.clearAllMocks()
  })

  it('resolves when target status is reached', async () => {
    getOrderMock.mockResolvedValue(orderWithStatus('payment_pending'))

    const order = await waitForOrderStatus(1, ['payment_pending'], {
      maxAttempts: 2,
      intervalMs: 1,
    })

    expect(order.status).toBe('payment_pending')
    expect(getOrderMock).toHaveBeenCalledTimes(1)
  })

  it('stops early on payment_failed without waiting full timeout', async () => {
    getOrderMock.mockResolvedValue(orderWithStatus('payment_failed'))

    const order = await waitForOrderStatus(1, ['payment_pending'], {
      maxAttempts: 10,
      intervalMs: 1,
    })

    expect(order.status).toBe('payment_failed')
    expect(getOrderMock).toHaveBeenCalledTimes(1)
  })

  it('throws after max attempts', async () => {
    getOrderMock.mockResolvedValue(orderWithStatus('created'))

    await expect(
      waitForOrderStatus(1, ['payment_pending'], { maxAttempts: 2, intervalMs: 1 }),
    ).rejects.toThrow(
      'We could not confirm your order is ready for payment in time. Stock reservation may still be processing—please try checkout again in a moment.',
    )

    expect(getOrderMock).toHaveBeenCalledTimes(2)
  })
})