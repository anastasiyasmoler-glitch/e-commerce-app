import { isAxiosError } from 'axios'

export { networkErrorMessage } from '@spa-shared/http/sanitizeUserMessage'

export function isNetworkError(error: unknown): boolean {
  return isAxiosError(error) && error.response === undefined
}

export function isNotFoundError(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 404
}