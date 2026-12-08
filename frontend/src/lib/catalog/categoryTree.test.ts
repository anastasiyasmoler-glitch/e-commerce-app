import { describe, expect, it } from 'vitest'
import type { CatalogCategory } from '@/api/catalogApi'
import {
  categoryAncestors,
  findCategoryBySlugInMap,
  type CategoryMap,
} from '@/lib/catalog/categoryTree'

function category(id: number, slug: string, parentId: number | null): CatalogCategory {
  return {
    id,
    slug,
    name: `Category ${id}`,
    parent_id: parentId,
    store_id: 1,
  }
}

describe('categoryTree', () => {
  it('findCategoryBySlugInMap resolves deep nodes from a BFS-built map', () => {
    const map: CategoryMap = new Map([
      [1, category(1, 'root', null)],
      [2, category(2, 'child', 1)],
      [3, category(3, 'grandchild', 2)],
    ])

    expect(findCategoryBySlugInMap(map, 'grandchild')?.id).toBe(3)
    expect(findCategoryBySlugInMap(map, 'missing')).toBeNull()
  })

  it('categoryAncestors walks parent chain without cycles', () => {
    const map: CategoryMap = new Map([
      [1, category(1, 'root', null)],
      [2, category(2, 'child', 1)],
      [3, category(3, 'grandchild', 2)],
    ])
    const leaf = map.get(3)!

    const trail = categoryAncestors(leaf, map)
    expect(trail.map((item) => item.id)).toEqual([1, 2, 3])
  })
})
