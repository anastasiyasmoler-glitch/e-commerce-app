import { isAxiosError } from 'axios'

export function isNetworkError(error: unknown): boolean {
  return isAxiosError(error) && error.response === undefined
}

export function isNotFoundError(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 404
}

export function networkErrorMessage(): string {
  return 'Connection problem. Check your network and try again.'
}