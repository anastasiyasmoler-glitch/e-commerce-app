const DEV_DIAGNOSTIC_PATTERN =
  /(\.env\b|STRIPE_|OPENSEARCH|OpenSearch|snapshot|webhook|kafka|order stack|catalog events)/i

export function sanitizeUserFacingMessage(message: string): string {
  const trimmed = message.trim()
  if (trimmed === '') {
    return 'Something went wrong. Please try again.'
  }

  const isDev = typeof import.meta !== 'undefined' && import.meta.env?.DEV === true
  if (isDev || !DEV_DIAGNOSTIC_PATTERN.test(trimmed)) {
    return trimmed
  }

  return 'Something went wrong. Please try again.'
}

export function networkErrorMessage(): string {
  return 'Connection problem. Check your network and try again.'
}