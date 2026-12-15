import type { CatalogProduct } from '@/api/catalogApi'
import type { SearchItem } from '@/api/searchApi'
import { productImagePublicUrl } from '@/lib/catalog/productImageUrl'

export function searchItemToCatalogProduct(item: SearchItem): CatalogProduct {
  return {
    id: Number(item.id),
    store_id: Number(item.store_id),
    category_id: Number(item.category_id),
    name: item.name,
    slug: item.slug,
    description: item.description ?? null,
    sku: item.sku ?? '',
    price: item.price,
    attributes: item.attributes,
    image_url: productImagePublicUrl(item.image),
    stock: {
      available: item.available ? 1 : 0,
    },
  }
}