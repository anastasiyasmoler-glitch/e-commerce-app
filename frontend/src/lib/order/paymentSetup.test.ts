import { AxiosError, type AxiosResponse } from 'axios'
import { describe, expect, it } from 'vitest'
import {
  PAYMENT_SETUP_MAX_RETRIES,
  shouldRetryPaymentSetup,
  isPaymentSetupPending,
} from '@/lib/order/paymentSetup'

function axios404(): AxiosError {
  return new AxiosError('Not Found', '404', undefined, undefined, {
    status: 404,
    statusText: 'Not Found',
    data: {},
    headers: {},
    config: {},
  } as AxiosResponse)
}

describe('paymentSetup', () => {
  it('treats payment 404 as pending setup', () => {
    expect(isPaymentSetupPending(axios404())).toBe(true)
    expect(isPaymentSetupPending(new Error('network'))).toBe(false)
  })

  it('retries 404 until max attempts', () => {
    const error = axios404()
    expect(shouldRetryPaymentSetup(0, error)).toBe(true)
    expect(shouldRetryPaymentSetup(PAYMENT_SETUP_MAX_RETRIES - 1, error)).toBe(true)
    expect(shouldRetryPaymentSetup(PAYMENT_SETUP_MAX_RETRIES, error)).toBe(false)
  })
})