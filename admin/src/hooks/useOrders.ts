import { useQuery } from '@tanstack/react-query'
import { adminKeys, fetchOrders } from '@/api/adminApi'

export function useOrders(page: number, status: string) {
  return useQuery({
    queryKey: adminKeys.ordersList(page, status),
    queryFn: () => fetchOrders(page, 20, status),
    placeholderData: (previous) => previous,
  })
}