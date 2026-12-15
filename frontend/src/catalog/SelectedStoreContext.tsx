import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import type { CatalogStore } from '@/api/catalogApi'
import { useStores } from '@/hooks/useStores'
import {
  readSelectedStoreId,
  writeSelectedStoreId,
} from '@/lib/catalog/selectedStoreStorage'
import { SelectedStoreContext, type SelectedStoreContextValue } from '@/catalog/useSelectedStore'

function resolveSelectedId(stores: CatalogStore[], selectedId: number | null): number | null {
  if (stores.length === 0) {
    return selectedId
  }

  if (selectedId !== null && stores.some((store) => store.id === selectedId)) {
    return selectedId
  }

  return stores[0]?.id ?? null
}

export function SelectedStoreProvider({ children }: { children: ReactNode }) {
  const storesQuery = useStores()
  const stores = useMemo(() => storesQuery.data ?? [], [storesQuery.data])
  const [selectedId, setSelectedId] = useState<number | null>(() => readSelectedStoreId())

  const effectiveSelectedId = useMemo(
    () => resolveSelectedId(stores, selectedId),
    [stores, selectedId],
  )

  useEffect(() => {
    if (stores.length === 0 || effectiveSelectedId === selectedId) {
      return
    }

    writeSelectedStoreId(effectiveSelectedId)
  }, [stores.length, effectiveSelectedId, selectedId])

  const selectedStore =
    stores.find((store) => store.id === effectiveSelectedId) ?? stores[0] ?? null

  const selectStore = useCallback((store: CatalogStore) => {
    setSelectedId(store.id)
    writeSelectedStoreId(store.id)
  }, [])

  const value = useMemo(
    (): SelectedStoreContextValue => ({
      stores,
      selectedStore,
      selectStore,
      isPending: storesQuery.isPending,
      isError: storesQuery.isError,
    }),
    [stores, selectedStore, selectStore, storesQuery.isPending, storesQuery.isError],
  )

  return <SelectedStoreContext.Provider value={value}>{children}</SelectedStoreContext.Provider>
}