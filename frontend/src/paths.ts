export const paths = {
  home: '/',
  profile: '/profile',
  assistant: '/assistant',
  catalog: '/categories',
  stores: '/#stores',
  category: '/categories/:slug',
  product: '/products/:id',
  search: '/search',
  cart: '/cart',
  checkout: '/checkout',
  orders: '/profile/orders',
  order: '/orders/:id',
  orderConfirmation: '/orders/:id/confirmation',
  orderPay: '/orders/:id/pay',
  googleCallback: '/auth/google/callback',
} as const

export function searchPath(query?: string): string {
  if (!query?.trim()) {
    return paths.search
  }
  return `${paths.search}?q=${encodeURIComponent(query.trim())}`
}

export function categoryPath(slug: string): string {
  return `/categories/${slug}`
}

export function productPath(id: number): string {
  return `/products/${id}`
}

export function orderPath(id: number): string {
  return `/orders/${id}`
}

export function orderConfirmationPath(id: number): string {
  return `/orders/${id}/confirmation`
}

export function orderPayPath(id: number): string {
  return `/orders/${id}/pay`
}
