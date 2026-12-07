import { useMutation, useQueryClient } from '@tanstack/react-query'
import { authKeys, me, register, type MeResponse } from '@/api/authApi'
import { orderKeys } from '@/api/orderApi'

export function useRegister() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: async (values: Parameters<typeof register>[0]) => {
      await register(values)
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
