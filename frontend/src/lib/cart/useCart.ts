import { useContext } from 'react'
import { CartContext, type CartContextValue } from '@/lib/cart/cartContext'

export function useCart(): CartContextValue {
  const context = useContext(CartContext)
  if (!context) {
    throw new Error('useCart must be used within CartProvider')
  }

  return context
}