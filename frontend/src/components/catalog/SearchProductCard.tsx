import type { SearchItem } from '@/api/searchApi'
import { ProductCard } from '@/components/catalog/ProductCard'
import { searchItemToCatalogProduct } from '@/lib/search/searchItemToCatalogProduct'

export function SearchProductCard({ product, storeName }: { product: SearchItem; storeName: string }) {
  return <ProductCard product={searchItemToCatalogProduct(product)} storeName={storeName} />
}