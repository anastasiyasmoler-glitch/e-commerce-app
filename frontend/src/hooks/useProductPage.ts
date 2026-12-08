import toast from 'react-hot-toast'
import { useParams } from 'react-router-dom'
import { useSelectedStore } from '@/catalog/useSelectedStore'
import { useCart } from '@/lib/cart/useCart'
import { productImagePublicUrl } from '@/lib/catalog/productImageUrl'
import { useCategoryMap } from '@/hooks/useCategories'
import { categoryAncestors } from '@/lib/catalog/categoryTree'
import { useProduct } from '@/hooks/useProduct'
import { isNotFoundError } from '@/lib/http/networkError'

export type ProductPageStatus = 'loading' | 'no-store' | 'not-found' | 'error' | 'ready'

export function useProductPage() {
  const { id } = useParams()
  const productId = Number(id)
  const validId = Number.isFinite(productId) ? productId : undefined
  const { selectedStore, isPending: storesPending, isError: storesError } = useSelectedStore()
  const storeId = selectedStore?.id

  const productQuery = useProduct(storeId, validId)
  const categoryMapQuery = useCategoryMap(storeId)
  const cart = useCart()

  const product = productQuery.data
  const category =
    product?.category_id !== undefined
      ? categoryMapQuery.data?.get(product.category_id) ?? null
      : null
  const categoryTrail = categoryAncestors(category, categoryMapQuery.data ?? new Map())
  const inStock = (product?.stock.available ?? 0) > 0

  let status: ProductPageStatus = 'ready'
  if (storesPending || productQuery.isLoading) {
    status = 'loading'
  } else if (storesError || storeId === undefined) {
    status = 'no-store'
  } else if (productQuery.isError && isNotFoundError(productQuery.error)) {
    status = 'not-found'
  } else if (productQuery.isError) {
    status = 'error'
  } else if (!validId || !product) {
    status = 'not-found'
  }

  function addToCart() {
    if (!product || !selectedStore || !inStock) {
      return
    }
    cart.addLine(
      {
        productId: product.id,
        storeId: selectedStore.id,
        name: product.name,
        slug: product.slug,
        priceCents: product.price,
        imageUrl: productImagePublicUrl(product.image_url),
      },
      1,
    )
    toast.success('Added to cart')
  }

  return {
    status,
    selectedStore,
    product,
    category,
    categoryTrail,
    inStock,
    addToCart,
  }
}
