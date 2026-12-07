import { useEffect, useState, type ReactNode } from 'react'
import { useStores } from '@/hooks/useStores'
import {
  readSelectedStoreId,
  writeSelectedStoreId,
} from '@/lib/catalog/selectedStoreStorage'
import { SelectedStoreContext, type SelectedStoreContextValue } from '@/catalog/useSelectedStore'

export function SelectedStoreProvider({ children }: { children: ReactNode }) {
  const storesQuery = useStores()
  const stores = storesQuery.data ?? []
  const [selectedId, setSelectedId] = useState<number | null>(() => readSelectedStoreId())

  useEffect(() => {
    if (stores.length === 0) {
      return
    }

    const selectedExists =
      selectedId !== null && stores.some((store) => store.id === selectedId)

    if (!selectedExists) {
      const fallback = stores[0]?.id ?? null
      setSelectedId(fallback)
      writeSelectedStoreId(fallback)
    }
  }, [stores, selectedId])

  const selectedStore = stores.find((store) => store.id === selectedId) ?? stores[0] ?? null

  const value: SelectedStoreContextValue = {
    stores,
    selectedStore,
    selectStore: (store) => {
      setSelectedId(store.id)
      writeSelectedStoreId(store.id)
    },
    isPending: storesQuery.isPending,
    isError: storesQuery.isError,
  }

  return <SelectedStoreContext.Provider value={value}>{children}</SelectedStoreContext.Provider>
}