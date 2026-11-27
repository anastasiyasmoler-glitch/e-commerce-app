import { queryOptions, useQuery } from '@tanstack/react-query'
import { authKeys, restoreSession } from '@/api/authApi'

export const sessionQueryOptions = queryOptions({
  queryKey: authKeys.session,
  queryFn: restoreSession,
  // Re-check refresh cookie periodically so a stale session flag does not block 401 retry.
  staleTime: 5 * 60 * 1000,
})

export function useSession() {
  return useQuery(sessionQueryOptions)
}
