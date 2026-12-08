import { describe, expect, it } from 'vitest'
import {
  networkErrorMessage,
  sanitizeUserFacingMessage,
} from '@spa-shared/http/sanitizeUserMessage'

describe('sanitizeUserFacingMessage', () => {
  it('returns a generic message for diagnostic copy in production mode', () => {
    const prev = import.meta.env.DEV
    ;(import.meta.env as { DEV?: boolean }).DEV = false

    expect(sanitizeUserFacingMessage('OpenSearch snapshot failed')).toBe(
      'Something went wrong. Please try again.',
    )
    expect(sanitizeUserFacingMessage('Payment declined')).toBe('Payment declined')

    ;(import.meta.env as { DEV?: boolean }).DEV = prev
  })

  it('exposes a stable network error copy', () => {
    expect(networkErrorMessage()).toBe(
      'Connection problem. Check your network and try again.',
    )
  })
})
