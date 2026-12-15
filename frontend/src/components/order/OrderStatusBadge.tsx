import { orderStatusLabel } from '@/lib/order/orderStatus'

type OrderStatusBadgeProps = {
  status: string
  label?: string
}

export function OrderStatusBadge({ status, label }: OrderStatusBadgeProps) {
  return (
    <span className="inline-flex rounded-[6px] border border-line bg-subtle px-2 py-0.5 text-[12px] font-medium text-ink">
      {label ?? orderStatusLabel(status)}
    </span>
  )
}
