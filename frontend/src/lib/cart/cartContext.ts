import { createContext } from 'react'
import type { CartLine } from '@/lib/cart/types'

export type CartContextValue = {
  lines: CartLine[]
  itemCount: number
  subtotalCents: number
  addLine: (line: Omit<CartLine, 'quantity'>, quantity?: number) => void
  setQuantity: (productId: number, quantity: number) => void
  removeLine: (productId: number) => void
  clear: () => void
}

export const CartContext = createContext<CartContextValue | null>(null)