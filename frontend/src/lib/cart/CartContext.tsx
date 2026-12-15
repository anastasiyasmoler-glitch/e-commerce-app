import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { useMe } from '@/hooks/useMe'
import { useSession } from '@/hooks/useSession'
import {
  readCartLinesFromStorage,
  writeCartLinesToStorage,
} from '@/lib/cart/cartStorage'
import { clearCheckoutSessionStorage } from '@/lib/cart/clearCheckoutSessionStorage'
import { CartContext, type CartContextValue } from '@/lib/cart/cartContext'
import type { CartLine } from '@/lib/cart/types'

const idleCartValue: CartContextValue = {
  lines: [],
  itemCount: 0,
  subtotalCents: 0,
  addLine: () => undefined,
  setQuantity: () => undefined,
  removeLine: () => undefined,
  clear: () => undefined,
}

function CartOwnerProvider({ ownerKey, children }: { ownerKey: string; children: ReactNode }) {
  const [lines, setLines] = useState<CartLine[]>(() => readCartLinesFromStorage(ownerKey))

  useEffect(() => {
    writeCartLinesToStorage(ownerKey, lines)
  }, [lines, ownerKey])

  const addLine = useCallback((line: Omit<CartLine, 'quantity'>, quantity = 1) => {
    const qty = Math.max(1, quantity)
    setLines((current) => {
      const existing = current.find((entry) => entry.productId === line.productId)
      if (existing) {
        return current.map((entry) =>
          entry.productId === line.productId
            ? { ...entry, quantity: entry.quantity + qty }
            : entry,
        )
      }

      return [...current, { ...line, quantity: qty }]
    })
  }, [])

  const setQuantity = useCallback((productId: number, quantity: number) => {
    setLines((current) => {
      if (quantity < 1) {
        return current.filter((entry) => entry.productId !== productId)
      }

      return current.map((entry) =>
        entry.productId === productId ? { ...entry, quantity } : entry,
      )
    })
  }, [])

  const removeLine = useCallback((productId: number) => {
    setLines((current) => current.filter((entry) => entry.productId !== productId))
  }, [])

  const clear = useCallback(() => {
    setLines((current) => (current.length === 0 ? current : []))
  }, [])

  const value = useMemo((): CartContextValue => {
    const itemCount = lines.reduce((sum, line) => sum + line.quantity, 0)
    const subtotalCents = lines.reduce(
      (sum, line) => sum + line.priceCents * line.quantity,
      0,
    )

    return {
      lines,
      itemCount,
      subtotalCents,
      addLine,
      setQuantity,
      removeLine,
      clear,
    }
  }, [lines, addLine, setQuantity, removeLine, clear])

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}

export function CartProvider({ children }: { children: ReactNode }) {
  const session = useSession()
  const me = useMe()
  const ownerKey =
    session.isFetched && session.data === true && me.data
      ? String(me.data.id)
      : session.isFetched && session.data === false
        ? 'guest'
        : null

  const previousOwnerRef = useRef<string | null>(null)

  useEffect(() => {
    if (ownerKey === null) {
      return
    }

    if (previousOwnerRef.current !== null && previousOwnerRef.current !== ownerKey) {
      clearCheckoutSessionStorage()
    }

    previousOwnerRef.current = ownerKey
  }, [ownerKey])

  if (ownerKey === null) {
    return <CartContext.Provider value={idleCartValue}>{children}</CartContext.Provider>
  }

  return (
    <CartOwnerProvider key={ownerKey} ownerKey={ownerKey}>
      {children}
    </CartOwnerProvider>
  )
}