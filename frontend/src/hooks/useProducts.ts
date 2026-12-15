import { keepPreviousData, useQuery } from '@tanstack/react-query'
import {
  catalogKeys,
  fetchProducts,
  type CatalogProductsParams,
} from '@/api/catalogApi'
import { useCategories, useCategoryBySlug } from './useCategories'

export function useProducts(
  storeId: number | undefined,
  params?: CatalogProductsParams & { section?: string },
) {
  const { section: _section, ...request } = params ?? {}

  return useQuery({
    queryKey: catalogKeys.products(storeId, params),
    queryFn: () => fetchProducts(storeId!, request),
    enabled: storeId !== undefined,
  })
}

export function useCategoryListing(
  storeId: number | undefined,
  slug: string | undefined,
  page: number,
  perPage: number,
) {
  const roots = useCategories(storeId)
  const slugCategory = useCategoryBySlug(storeId, slug)

  const current = slug === undefined ? null : (slugCategory.data ?? null)

  const categoryBySlug = {
    isLoading: Boolean(slug) && slugCategory.isLoading,
    isSuccess: !slug || slugCategory.isSuccess,
    data: slug && slugCategory.isSuccess ? current : undefined,
  }

  const children = useCategories(storeId, slug === undefined ? null : current?.id ?? null, {
    enabled: storeId !== undefined && (slug === undefined || current != null),
  })

  const categoryId = current?.id

  const products = useQuery({
    queryKey: catalogKeys.products(storeId, {
      category_id: categoryId,
      page,
      per_page: perPage,
    }),
    queryFn: () =>
      fetchProducts(storeId!, {
        category_id: categoryId,
        include_descendants: true,
        page,
        per_page: perPage,
      }),
    placeholderData: keepPreviousData,
    enabled:
      storeId !== undefined &&
      roots.isSuccess &&
      (!slug || categoryBySlug.isSuccess),
  })

  return { roots, current, children, categoryBySlug, products, pageSize: perPage }
}
