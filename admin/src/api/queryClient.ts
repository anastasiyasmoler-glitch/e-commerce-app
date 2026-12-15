import { QueryClient } from '@tanstack/react-query'
import { isNetworkError } from '@/lib/http/networkError'

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: (failureCount, error) => isNetworkError(error) && failureCount < 2,
      retryDelay: 1000,
      refetchOnWindowFocus: false,
    },
  },
})
