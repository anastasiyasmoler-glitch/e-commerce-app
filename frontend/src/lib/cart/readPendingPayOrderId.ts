function readStoredOrderId(key: string): number | null {
  const stored = sessionStorage.getItem(key)
  const parsed = stored !== null ? Number(stored) : Number.NaN
  return Number.isFinite(parsed) && parsed > 0 ? parsed : null
}

export function readPendingPayOrderId(cartFingerprint: string): number | null {
  if (typeof sessionStorage === 'undefined') {
    return null
  }

  const pendingOrderStorageKey = `checkout-pending-order:${cartFingerprint}`
  const fromFingerprint = readStoredOrderId(pendingOrderStorageKey)
  if (fromFingerprint !== null) {
    return fromFingerprint
  }

  for (let i = 0; i < sessionStorage.length; i += 1) {
    const key = sessionStorage.key(i)
    if (key?.startsWith('checkout-pending-order:')) {
      const orderId = readStoredOrderId(key)
      if (orderId !== null) {
        return orderId
      }
    }
  }

  return null
}