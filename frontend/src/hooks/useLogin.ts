import { useMutation, useQueryClient } from '@tanstack/react-query'
import { authKeys, login, me, type MeResponse } from '@/api/authApi'
import { orderKeys } from '@/api/orderApi'

export function useLogin() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (values: Parameters<typeof login>[0]) => {
      await login(values)
      return me()
    },
    onSuccess: (profile) => {
      const previous = queryClient.getQueryData<MeResponse>(authKeys.me)
      if (previous && previous.id !== profile.id) {
        queryClient.removeQueries({ queryKey: orderKeys.all })
      }
      queryClient.setQueryData(authKeys.session, true)
      queryClient.setQueryData(authKeys.me, profile)
    },
  })
}
