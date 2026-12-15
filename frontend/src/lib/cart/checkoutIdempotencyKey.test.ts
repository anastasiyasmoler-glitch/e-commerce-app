import { describe, expect, it, vi } from 'vitest'
import {
  checkoutIdempotencyStorageKey,
  getOrCreateCheckoutIdempotencyKey,
  rotateCheckoutIdempotencyKey,
} from '@/lib/cart/checkoutIdempotencyKey'

describe('checkoutIdempotencyKey', () => {
  it('uses a stable key for the same cart fingerprint in session storage', () => {
    const store = new Map<string, string>()
    const storage = {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => {
        store.set(key, value)
      },
    }
    const createId = vi.fn(() => 'uuid-1')

    const first = getOrCreateCheckoutIdempotencyKey('1:2|3:1', storage, createId)
    const second = getOrCreateCheckoutIdempotencyKey('1:2|3:1', storage, createId)

    expect(first).toBe('uuid-1')
    expect(second).toBe('uuid-1')
    expect(createId).toHaveBeenCalledTimes(1)
    expect(store.get(checkoutIdempotencyStorageKey('1:2|3:1'))).toBe('uuid-1')
  })

  it('creates a new key when the cart fingerprint changes', () => {
    const store = new Map<string, string>()
    const storage = {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => {
        store.set(key, value)
      },
    }
    let n = 0
    const createId = () => `uuid-${++n}`

    const a = getOrCreateCheckoutIdempotencyKey('1:1', storage, createId)
    const b = getOrCreateCheckoutIdempotencyKey('1:2', storage, createId)

    expect(a).toBe('uuid-1')
    expect(b).toBe('uuid-2')
  })

  it('rotate replaces the stored idempotency key', () => {
    const store = new Map<string, string>()
    const storage = {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => {
        store.set(key, value)
      },
    }

    getOrCreateCheckoutIdempotencyKey('9:1', storage, () => 'old-key')
    const rotated = rotateCheckoutIdempotencyKey('9:1', storage, () => 'new-key')

    expect(rotated).toBe('new-key')
    expect(store.get(checkoutIdempotencyStorageKey('9:1'))).toBe('new-key')
  })
})