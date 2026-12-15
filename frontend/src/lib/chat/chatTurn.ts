import type { RecommendedProduct } from '@/api/recommendationApi'

export type ChatTurn = {
  id: string
  role: 'user' | 'assistant'
  content: string
  products?: RecommendedProduct[]
}