import type { ReactNode } from 'react'
import { SearchFiltersContext, type SearchFiltersContextValue } from '@/components/catalog/searchFiltersContext'

export function SearchFiltersProvider({
  value,
  children,
}: {
  value: SearchFiltersContextValue
  children: ReactNode
}) {
  return <SearchFiltersContext.Provider value={value}>{children}</SearchFiltersContext.Provider>
}