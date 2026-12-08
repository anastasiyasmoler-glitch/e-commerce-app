import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { applyTokenResponse, authKeys, me, parseTokenFragment } from '@/api/authApi'
import { useQueryClient } from '@tanstack/react-query'
import { paths } from '@/paths'

export type GoogleCallbackStatus = 'working' | 'error'

function readCallbackError(searchParams: URLSearchParams): string | null {
  const oauthError = searchParams.get('error')
  if (oauthError) {
    return 'Google sign-in was cancelled or expired. Try again.'
  }

  const tokens = parseTokenFragment(window.location.hash)
  if (tokens === null) {
    return 'Google sign-in did not return a session. Try again.'
  }

  return null
}

export function useGoogleCallbackPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const immediateError = useMemo(() => readCallbackError(searchParams), [searchParams])
  const [status, setStatus] = useState<GoogleCallbackStatus>(() =>
    immediateError ? 'error' : 'working',
  )
  const [errorMessage, setErrorMessage] = useState<string | null>(() => immediateError)

  useEffect(() => {
    if (immediateError !== null) {
      return
    }

    const tokens = parseTokenFragment(window.location.hash)
    if (tokens === null) {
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
  }, [immediateError, navigate, queryClient])

  return { status, errorMessage }
}