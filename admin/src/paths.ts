export const paths = {
  login: '/login',
  analytics: '/analytics',
  orders: '/orders',
  orderDetail: (id: number) => `/orders/${id}`,
  notifications: '/notifications',
  users: '/users',
  recommendations: '/recommendations',
} as const
