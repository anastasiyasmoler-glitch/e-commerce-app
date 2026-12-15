export function clearCheckoutSessionStorage(): void {
  if (typeof sessionStorage === 'undefined') {
    return
  }

  for (let i = sessionStorage.length - 1; i >= 0; i -= 1) {
    const key = sessionStorage.key(i)
    if (key?.startsWith('checkout-pending-order:') || key?.startsWith('checkout-idempotency:')) {
      sessionStorage.removeItem(key)
    }
  }
}