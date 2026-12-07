const STORAGE_KEY = 'domo-selected-store-id'

export function readSelectedStoreId(): number | null {
  if (typeof window === 'undefined') {
    return null
  }

  const raw = window.localStorage.getItem(STORAGE_KEY)
  const parsed = raw !== null ? Number(raw) : Number.NaN

  return Number.isFinite(parsed) && parsed > 0 ? parsed : null
}

export function writeSelectedStoreId(storeId: number | null): void {
  if (typeof window === 'undefined') {
    return
  }

  if (storeId === null) {
    window.localStorage.removeItem(STORAGE_KEY)
    return
  }

  window.localStorage.setItem(STORAGE_KEY, String(storeId))
}