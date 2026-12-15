import { useState } from 'react'
import { useNotification, useNotifications, useReplayNotification } from '@/hooks/useNotifications'
import { NOTIFICATION_STATUS_LABEL } from '@/lib/notifications/filters'

export function useNotificationsPage() {
  const [page, setPageState] = useState(1)
  const [recipient, setRecipientState] = useState('')
  const [status, setStatusState] = useState('all')
  const [channel, setChannelState] = useState('all')
  const [from, setFromState] = useState('')
  const [to, setToState] = useState('')
  const [selectedId, setSelectedId] = useState<string | null>(null)

  const setPage = (next: number | ((value: number) => number)) => {
    setPageState((current) => (typeof next === 'function' ? next(current) : next))
  }

  const resetPage = () => setPageState(1)

  const setRecipient = (value: string) => {
    setRecipientState(value)
    resetPage()
  }

  const setStatus = (value: string) => {
    setStatusState(value)
    resetPage()
  }

  const setChannel = (value: string) => {
    setChannelState(value)
    resetPage()
  }

  const setFrom = (value: string) => {
    setFromState(value)
    resetPage()
  }

  const setTo = (value: string) => {
    setToState(value)
    resetPage()
  }

  const filters = {
    recipient,
    status,
    channel,
    from,
    to,
    page,
  }

  const list = useNotifications(filters)
  const detail = useNotification(selectedId)
  const replay = useReplayNotification()

  const rows = list.data?.data ?? []
  const meta = list.data?.meta
  const currentPage = meta?.current_page ?? page
  const lastPage = meta?.last_page ?? 1
  const total = meta?.total ?? rows.length
  const selected = detail.data
  const statusLabel = selected ? NOTIFICATION_STATUS_LABEL[selected.status] : null

  return {
    page,
    setPage,
    recipient,
    setRecipient,
    status,
    setStatus,
    channel,
    setChannel,
    from,
    setFrom,
    to,
    setTo,
    selectedId,
    setSelectedId,
    list,
    detail,
    rows,
    meta,
    currentPage,
    lastPage,
    total,
    selected,
    statusLabel,
    statusLabels: NOTIFICATION_STATUS_LABEL,
    replay,
  }
}
