import { useQuery } from '@tanstack/react-query'
import { catalogKeys, fetchCategories, fetchCategoryBySlug } from '@/api/catalogApi'
import {
  categoryNameMap,
  fetchCategoryMap,
  type CategoryMap,
} from '@/lib/catalog/categoryTree'

export function useCategories(
  storeId: number | undefined,
  parentId?: number | null,
  options?: { enabled?: boolean },
) {
  return useQuery({
    queryKey: catalogKeys.categories(storeId, parentId),
    queryFn: () => fetchCategories(storeId!, parentId ?? null),
    enabled: (options?.enabled ?? true) && storeId !== undefined,
  })
}

export function useCategoryBySlug(storeId: number | undefined, slug: string | undefined) {
  return useQuery({
    queryKey: catalogKeys.categoryBySlug(storeId, slug),
    queryFn: () => fetchCategoryBySlug(storeId!, slug!),
    enabled: storeId !== undefined && slug !== undefined && slug.length > 0,
  })
}

export function useCategoryMap(storeId: number | undefined) {
  return useQuery({
    queryKey: catalogKeys.categoryMap(storeId),
    queryFn: () => fetchCategoryMap(storeId!),
    enabled: storeId !== undefined,
    staleTime: 5 * 60 * 1000,
  })
}

/** id → name for search category facets (full tree, parallel per depth). */
export function useStoreCategoryNames(storeId: number | undefined) {
  const mapQuery = useCategoryMap(storeId)

  return {
    ...mapQuery,
    data: mapQuery.data ? categoryNameMap(mapQuery.data) : undefined,
  }
}

export type { CategoryMap }
