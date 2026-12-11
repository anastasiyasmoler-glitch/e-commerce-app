import { describe, expect, it } from 'vitest'
import type { RecommendedProduct } from '@/api/recommendationApi'
import type { ChatTurn } from '@/lib/chat/chatTurn'
import { mergeChatTurns } from '@/lib/chat/mergeChatTurns'

const sampleProduct: RecommendedProduct = {
  product_id: 1,
  store_id: 1,
  name: 'Desk',
  slug: 'desk',
  price_cents: 1000,
  score: 0.9,
  url: '/products/desk',
}

describe('mergeChatTurns', () => {
  it('does not duplicate turns that already exist in restored history', () => {
    const restored: ChatTurn[] = [
      { id: '1', role: 'user', content: 'Minimal desk for a small room' },
      {
        id: '2',
        role: 'assistant',
        content: 'No close matches found in this store.',
      },
    ]
    const session: ChatTurn[] = [
      { id: '3', role: 'user', content: 'Minimal desk for a small room' },
      {
        id: '4',
        role: 'assistant',
        content: 'No close matches found in this store.',
        products: [sampleProduct],
      },
    ]

    const merged = mergeChatTurns(restored, session)

    expect(merged).toHaveLength(2)
    expect(merged[0].content).toBe('Minimal desk for a small room')
    expect(merged[1].products).toHaveLength(1)
  })

  it('appends in-flight session turns that are not in history yet', () => {
    const restored: ChatTurn[] = [
      { id: '1', role: 'user', content: 'first' },
      { id: '2', role: 'assistant', content: 'reply one' },
    ]
    const session: ChatTurn[] = [{ id: '3', role: 'user', content: 'second question' }]

    const merged = mergeChatTurns(restored, session)

    expect(merged).toHaveLength(3)
    expect(merged[2].content).toBe('second question')
  })
})