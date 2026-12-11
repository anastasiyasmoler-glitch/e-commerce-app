const storageKeyPrefix = 'checkout-idempotency:'

export function checkoutIdempotencyStorageKey(cartFingerprint: string): string {
  return `${storageKeyPrefix}${cartFingerprint}`
}

/**
 * Stable Idempotency-Key for checkout while the cart fingerprint is unchanged and the tab session persists.
 */
export function getOrCreateCheckoutIdempotencyKey(
  cartFingerprint: string,
  storage: Pick<Storage, 'getItem' | 'setItem'> | null | undefined,
  createId: () => string = () => crypto.randomUUID(),
): string {
  if (storage === null || storage === undefined) {
    return createId()
  }

  const storageKey = checkoutIdempotencyStorageKey(cartFingerprint)
  const existing = storage.getItem(storageKey)

  if (existing !== null && existing !== '') {
    return existing
  }

  const created = createId()
  storage.setItem(storageKey, created)

  return created
}

export function rotateCheckoutIdempotencyKey(
  cartFingerprint: string,
  storage: Pick<Storage, 'setItem'> | null | undefined,
  createId: () => string = () => crypto.randomUUID(),
): string {
  const created = createId()
  if (storage !== null && storage !== undefined) {
    storage.setItem(checkoutIdempotencyStorageKey(cartFingerprint), created)
  }
  return created
}