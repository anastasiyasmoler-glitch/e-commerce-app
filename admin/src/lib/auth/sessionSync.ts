import type { TokenResponse } from '@/api/authApi'

const CHANNEL_NAME = 'ecommerce-auth-session'
const REFRESH_LOCK_NAME = 'ecommerce-auth-refresh'

type SessionMessage =
  | { type: 'tokens'; tokens: TokenResponse }
  | { type: 'logout' }

export type AuthSessionSyncHandlers = {
  onTokens: (tokens: TokenResponse) => void
  onLogout: () => void
}

export function subscribeAuthSession(handlers: AuthSessionSyncHandlers): () => void {
  if (typeof BroadcastChannel === 'undefined') {
    return () => {}
  }

  const channel = new BroadcastChannel(CHANNEL_NAME)
  channel.onmessage = (event: MessageEvent<SessionMessage>) => {
    const message = event.data
    if (message?.type === 'tokens') {
      handlers.onTokens(message.tokens)
    }
    if (message?.type === 'logout') {
      handlers.onLogout()
    }
  }

  return () => {
    channel.close()
  }
}

export function broadcastAuthTokens(tokens: TokenResponse): void {
  if (typeof BroadcastChannel === 'undefined') {
    return
  }

  const channel = new BroadcastChannel(CHANNEL_NAME)
  channel.postMessage({ type: 'tokens', tokens } satisfies SessionMessage)
  channel.close()
}

export function broadcastAuthLogout(): void {
  if (typeof BroadcastChannel === 'undefined') {
    return
  }

  const channel = new BroadcastChannel(CHANNEL_NAME)
  channel.postMessage({ type: 'logout' } satisfies SessionMessage)
  channel.close()
}

export async function withRefreshLock<T>(run: () => Promise<T>): Promise<T> {
  if (typeof navigator !== 'undefined' && navigator.locks?.request) {
    return navigator.locks.request(REFRESH_LOCK_NAME, run)
  }

  return run()
}