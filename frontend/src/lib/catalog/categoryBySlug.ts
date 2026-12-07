import { fetchCategoryBySlug } from '@/api/catalogApi'

export async function findCategoryBySlug(storeId: number, slug: string) {
  return fetchCategoryBySlug(storeId, slug)
}