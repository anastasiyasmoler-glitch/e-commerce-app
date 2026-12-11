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
  return readStoredOrderId(pendingOrderStorageKey)
}

export function clearPendingPayOrderStorage(cartFingerprint: string, orderId?: number | null): void {
  if (typeof sessionStorage === 'undefined') {
    return
  }

  sessionStorage.removeItem(`checkout-pending-order:${cartFingerprint}`)
  if (orderId !== null && orderId !== undefined && orderId > 0) {
    sessionStorage.removeItem(`checkout-pending-order:#${orderId}`)
  }
}