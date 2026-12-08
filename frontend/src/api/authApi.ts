import { isAxiosError } from 'axios'
import { clearDisplayName, writeDisplayName } from '@/auth/displayName'
import {
  broadcastAuthLogout,
  broadcastAuthTokens,
  subscribeAuthSession,
  withRefreshLock,
} from '@/lib/auth/sessionSync'
import { getAccessToken, http, setAccessToken } from './http'
import { queryClient } from './queryClient'
import type { LoginValues, RegisterValues } from '@/lib/validators/auth'

export type TokenResponse = {
  access_token: string
  token_type: string
  expires_in: number
}

export type MeResponse = {
  id: number
  name: string
  phone: string | null
  email: string
  roles: string[]
}

export const authKeys = {
  all: ['auth'] as const,
  session: ['auth', 'session'] as const,
  me: ['auth', 'me'] as const,
}

let sessionRestored: boolean | null = null
let refreshTimer: ReturnType<typeof setTimeout> | null = null
let applyingRemoteTokens = false

subscribeAuthSession({
  onTokens: (tokens) => {
    applyingRemoteTokens = true
    try {
      rememberAccess(tokens)
    } finally {
      applyingRemoteTokens = false
    }
  },
  onLogout: () => {
    setAccessToken(null)
    clearDisplayName()
    resetSessionRestore()
    queryClient.setQueryData(authKeys.session, false)
    queryClient.removeQueries({ queryKey: authKeys.me })
  },
})

function scheduleAccessRefresh(expiresIn: number): void {
  if (refreshTimer !== null) {
    clearTimeout(refreshTimer)
  }

  const delaySeconds = Math.max(expiresIn - 60, 5)
  refreshTimer = setTimeout(() => {
    void refreshOnce().catch(() => {
      setAccessToken(null)
      clearDisplayName()
      resetSessionRestore()
      queryClient.setQueryData(authKeys.session, false)
      queryClient.removeQueries({ queryKey: authKeys.me })
    })
  }, delaySeconds * 1000)
}

function rememberAccess(tokens: TokenResponse): TokenResponse {
  setAccessToken(tokens.access_token)
  sessionRestored = true
  scheduleAccessRefresh(tokens.expires_in)
  if (!applyingRemoteTokens) {
    broadcastAuthTokens(tokens)
  }
  return tokens
}

export function applyTokenResponse(tokens: TokenResponse): TokenResponse {
  return rememberAccess(tokens)
}

export function googleStartUrl(): string {
  return `${http.defaults.baseURL}/auth/google`
}

export function parseTokenFragment(hash: string): TokenResponse | null {
  const trimmed = hash.startsWith('#') ? hash.slice(1) : hash
  if (trimmed === '') {
    return null
  }

  const params = new URLSearchParams(trimmed)
  const accessToken = params.get('access_token')
  const expiresIn = Number(params.get('expires_in'))

  if (accessToken === null || accessToken === '' || !Number.isFinite(expiresIn)) {
    return null
  }

  return {
    access_token: accessToken,
    token_type: params.get('token_type') ?? 'bearer',
    expires_in: expiresIn,
  }
}

export function resetSessionRestore(): void {
  sessionRestored = null
}

export async function restoreSession(): Promise<boolean> {
  if (sessionRestored !== null) {
    return sessionRestored
  }

  try {
    await refreshOnce()
    sessionRestored = true
  } catch {
    setAccessToken(null)
    clearDisplayName()
    sessionRestored = false
  }

  return sessionRestored
}

export async function login(values: LoginValues): Promise<TokenResponse> {
  const { data } = await http.post<TokenResponse>('/login', values)
  return rememberAccess(data)
}

export async function register(values: RegisterValues): Promise<TokenResponse> {
  const { data } = await http.post<TokenResponse>('/register', {
    ...values,
    password_confirmation: values.password,
  })
  return rememberAccess(data)
}

export async function refresh(): Promise<TokenResponse> {
  const { data } = await http.post<TokenResponse>('/refresh')
  return rememberAccess(data)
}

let refreshPromise: Promise<TokenResponse> | null = null

export function refreshOnce(): Promise<TokenResponse> {
  refreshPromise ??= withRefreshLock(() => refresh()).finally(() => {
    refreshPromise = null
  })

  return refreshPromise
}

http.interceptors.response.use(
  (response) => response,
  async (error: unknown) => {
    if (!isAxiosError(error) || !error.config) {
      return Promise.reject(error)
    }

    const original = error.config as typeof error.config & { _retried?: boolean }
    const url: string = original.url ?? ''

    if (
      error.response?.status !== 401 ||
      original._retried ||
      url === '/refresh' ||
      url === '/login' ||
      url === '/register' ||
      url === '/logout'
    ) {
      return Promise.reject(error)
    }

    original._retried = true

    try {
      await refreshOnce()
    } catch {
      setAccessToken(null)
      clearDisplayName()
      resetSessionRestore()
      queryClient.setQueryData(authKeys.session, false)
      queryClient.removeQueries({ queryKey: authKeys.me })
      return Promise.reject(error)
    }

    const token = getAccessToken()
    if (token) {
      original.headers.Authorization = `Bearer ${token}`
    }

    return http(original)
  },
)

export async function logout(): Promise<void> {
  await http.post('/logout')
  setAccessToken(null)
  clearDisplayName()
  resetSessionRestore()
  broadcastAuthLogout()
}

export async function me(): Promise<MeResponse> {
  const { data } = await http.get<MeResponse>('/me')
  writeDisplayName(data.name)
  return data
}
