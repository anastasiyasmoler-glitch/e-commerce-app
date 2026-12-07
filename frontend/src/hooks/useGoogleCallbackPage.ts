import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { applyTokenResponse, authKeys, me, parseTokenFragment } from '@/api/authApi'
import { useQueryClient } from '@tanstack/react-query'
import { paths } from '@/paths'

export type GoogleCallbackStatus = 'working' | 'error'

export function useGoogleCallbackPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [status, setStatus] = useState<GoogleCallbackStatus>('working')
  const [errorMessage, setErrorMessage] = useState<string | null>(null)

  useEffect(() => {
    const oauthError = searchParams.get('error')
    if (oauthError) {
      setStatus('error')
      setErrorMessage('Google sign-in was cancelled or expired. Try again.')
      return
    }

    const tokens = parseTokenFragment(window.location.hash)
    if (tokens === null) {
      setStatus('error')
      setErrorMessage('Google sign-in did not return a session. Try again.')
      return
    }

    let cancelled = false

    void (async () => {
      try {
        applyTokenResponse(tokens)
        const profile = await me()
        if (cancelled) {
          return
        }
        queryClient.setQueryData(authKeys.session, true)
        queryClient.setQueryData(authKeys.me, profile)
        navigate(paths.home, { replace: true })
      } catch {
        if (!cancelled) {
          setStatus('error')
          setErrorMessage('Could not finish Google sign-in. Try again.')
        }
      }
    })()

    return () => {
      cancelled = true
    }
  }, [navigate, queryClient, searchParams])

  return { status, errorMessage }
}