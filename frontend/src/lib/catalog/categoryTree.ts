import { fetchCategories, type CatalogCategory } from '@/api/catalogApi'

export type CategoryMap = Map<number, CatalogCategory>

async function walkCategoryLevels(
  storeId: number,
  map: CategoryMap,
  parentIds: Array<number | null>,
): Promise<void> {
  if (parentIds.length === 0) {
    return
  }

  const rows = await Promise.all(parentIds.map((parentId) => fetchCategories(storeId, parentId)))
  const nextParentIds: number[] = []

  for (const level of rows) {
    for (const category of level) {
      if (map.has(category.id)) {
        continue
      }
      map.set(category.id, category)
      nextParentIds.push(category.id)
    }
  }

  await walkCategoryLevels(storeId, map, nextParentIds)
}

export async function fetchCategoryMap(storeId: number): Promise<CategoryMap> {
  const map: CategoryMap = new Map()
  await walkCategoryLevels(storeId, map, [null])
  return map
}

export function categoryAncestors(
  category: CatalogCategory | null | undefined,
  map: CategoryMap,
): CatalogCategory[] {
  if (!category) {
    return []
  }

  const trail: CatalogCategory[] = []
  let current: CatalogCategory | undefined = category
  const seen = new Set<number>()

  while (current && !seen.has(current.id)) {
    seen.add(current.id)
    trail.unshift(current)
    if (current.parent_id === null) {
      break
    }
    current = map.get(current.parent_id)
  }

  return trail
}

export function categoryNameMap(map: CategoryMap): Record<string, string> {
  const names: Record<string, string> = {}
  for (const category of map.values()) {
    names[String(category.id)] = category.name
  }
  return names
}

export function findCategoryBySlugInMap(
  map: CategoryMap,
  slug: string,
): CatalogCategory | null {
  for (const category of map.values()) {
    if (category.slug === slug) {
      return category
    }
  }
  return null
}