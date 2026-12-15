import { isAxiosError } from 'axios'

/** Order is payable but PaymentIntent row may still be creating (GET /payment → 404). */
export function isPaymentSetupPending(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 404
}

/** PaymentIntent already succeeded — order left payment_pending (GET /payment → 422). */
export function isPaymentAlreadyComplete(error: unknown): boolean {
  return isAxiosError(error) && error.response?.status === 422
}

export const PAYMENT_SETUP_MAX_RETRIES = 60

export const PAYMENT_SETUP_RETRY_MS = 1000

export function shouldRetryPaymentSetup(failureCount: number, error: unknown): boolean {
  return isPaymentSetupPending(error) && failureCount < PAYMENT_SETUP_MAX_RETRIES
}