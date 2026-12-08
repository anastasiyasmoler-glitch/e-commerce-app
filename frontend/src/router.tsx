import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter } from 'react-router-dom'
import { RequireAuth } from './components/auth/RequireAuth'
import { StoreLayout } from './components/layout/StoreLayout'
import { PageLoading } from './components/ui/loading-screen'
import { CategoryPage } from './pages/CategoryPage'
import { HomePage } from './pages/HomePage'
import { ProductPage } from './pages/ProductPage'
import { paths } from './paths'
import { CartPage } from './pages/CartPage'
import { ProfilePage } from './pages/ProfilePage'
import { SearchPage } from './pages/SearchPage'
import { NotFoundPage } from './pages/NotFoundPage'
import { GoogleCallbackPage } from './pages/GoogleCallbackPage'

const ChatPage = lazy(() =>
  import('./pages/ChatPage').then((module) => ({ default: module.ChatPage })),
)
const CheckoutPage = lazy(() =>
  import('./pages/CheckoutPage').then((module) => ({ default: module.CheckoutPage })),
)
const OrderDetailPage = lazy(() =>
  import('./pages/OrderDetailPage').then((module) => ({ default: module.OrderDetailPage })),
)
const OrderConfirmationPage = lazy(() =>
  import('./pages/OrderConfirmationPage').then((module) => ({
    default: module.OrderConfirmationPage,
  })),
)
const OrdersPage = lazy(() =>
  import('./pages/OrdersPage').then((module) => ({ default: module.OrdersPage })),
)

function LazyPage({ children }: { children: ReactNode }) {
  return <Suspense fallback={<PageLoading />}>{children}</Suspense>
}

export const router = createBrowserRouter([
  {
    path: paths.home,
    element: <StoreLayout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: 'categories', element: <CategoryPage /> },
      { path: 'categories/:slug', element: <CategoryPage /> },
      { path: 'products/:id', element: <ProductPage /> },
      { path: 'search', element: <SearchPage /> },
      { path: 'cart', element: <CartPage /> },
      { path: 'auth/google/callback', element: <GoogleCallbackPage /> },
      {
        element: <RequireAuth />,
        children: [
          { path: 'profile', element: <ProfilePage /> },
          {
            path: 'assistant',
            element: (
              <LazyPage>
                <ChatPage />
              </LazyPage>
            ),
          },
          {
            path: 'checkout',
            element: (
              <LazyPage>
                <CheckoutPage />
              </LazyPage>
            ),
          },
          {
            path: 'orders',
            element: (
              <LazyPage>
                <OrdersPage />
              </LazyPage>
            ),
          },
          {
            path: 'orders/:id/confirmation',
            element: (
              <LazyPage>
                <OrderConfirmationPage />
              </LazyPage>
            ),
          },
          {
            path: 'orders/:id',
            element: (
              <LazyPage>
                <OrderDetailPage />
              </LazyPage>
            ),
          },
        ],
      },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
])