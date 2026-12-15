/** Matches order CancelOrderService::CANCELLABLE_STATUSES (SAGA-3). */
export const ORDER_CANCELLABLE_STATUSES = [
  'created',
  'stock_reserved',
  'payment_pending',
] as const

export type OrderCancellableStatus = (typeof ORDER_CANCELLABLE_STATUSES)[number]

export function isOrderCancellableStatus(status: string): status is OrderCancellableStatus {
  return (ORDER_CANCELLABLE_STATUSES as readonly string[]).includes(status)
}