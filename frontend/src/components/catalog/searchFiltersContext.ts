import { createContext, useContext } from 'react'
import type { SearchFacetValue } from '@/api/searchApi'

export type SearchFiltersContextValue = {
  activeSort: NonNullable<'relevance' | 'price_asc' | 'price_desc'>
  setSort: (sort: 'relevance' | 'price_asc' | 'price_desc') => void
  activeAvailable: boolean | undefined
  setAvailableFilter: (value: boolean | undefined) => void
  availableFacets: SearchFacetValue[]
  priceFacets: SearchFacetValue[]
  activePriceMin: number | undefined
  activePriceMax: number | undefined
  applyPriceFacet: (facetKey: string) => void
  clearPriceFilter: () => void
  categories: SearchFacetValue[]
  activeCategoryIds: string[]
  toggleCategory: (categoryId: string) => void
  clearCategories: () => void
  attributeFacets: Record<string, SearchFacetValue[]>
  activeAttributes: Record<string, string>
  toggleAttribute: (code: string, value: string) => void
  clearAttributes: () => void
}

export const SearchFiltersContext = createContext<SearchFiltersContextValue | null>(null)

export function useSearchFilters(): SearchFiltersContextValue {
  const value = useContext(SearchFiltersContext)
  if (value === null) {
    throw new Error('useSearchFilters must be used within SearchFiltersProvider')
  }
  return value
}