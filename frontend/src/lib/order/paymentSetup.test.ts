import { AxiosError, type AxiosResponse } from 'axios'
import { describe, expect, it } from 'vitest'
import {
  PAYMENT_SETUP_MAX_RETRIES,
  shouldRetryPaymentSetup,
  isPaymentAlreadyComplete,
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

  it('treats payment 422 as already complete', () => {
    const error = new AxiosError('Unprocessable', '422', undefined, undefined, {
      status: 422,
      statusText: 'Unprocessable Entity',
      data: {},
      headers: {},
      config: {},
    } as AxiosResponse)
    expect(isPaymentAlreadyComplete(error)).toBe(true)
    expect(isPaymentAlreadyComplete(axios404())).toBe(false)
  })

  it('retries 404 until max attempts', () => {
    const error = axios404()
    expect(shouldRetryPaymentSetup(0, error)).toBe(true)
    expect(shouldRetryPaymentSetup(PAYMENT_SETUP_MAX_RETRIES - 1, error)).toBe(true)
    expect(shouldRetryPaymentSetup(PAYMENT_SETUP_MAX_RETRIES, error)).toBe(false)
  })
})