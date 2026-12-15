import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter, Navigate } from 'react-router-dom'
import { RequireAdmin } from '@/components/auth/RequireAdmin'
import { RequireRole } from '@/components/auth/RequireRole'
import { AdminLayout } from '@/components/layout/AdminLayout'
import { LoadingScreen } from '@/components/ui/loading-screen'
import { LoginPage } from '@/pages/LoginPage'
import { OrderDetailPage } from '@/pages/OrderDetailPage'
import { OrdersPage } from '@/pages/OrdersPage'
import { RedirectToCatalogFilament } from '@/pages/RedirectToCatalogFilament'
import { NotFoundPage } from '@/pages/NotFoundPage'
import { UsersPage } from '@/pages/UsersPage'
import { paths } from './paths'

const AnalyticsPage = lazy(() =>
  import('@/pages/AnalyticsPage').then((module) => ({ default: module.AnalyticsPage })),
)
const NotificationsPage = lazy(() =>
  import('@/pages/NotificationsPage').then((module) => ({
    default: module.NotificationsPage,
  })),
)
const RecommendationsPage = lazy(() =>
  import('@/pages/RecommendationsPage').then((module) => ({
    default: module.RecommendationsPage,
  })),
)

const segment = (path: string) => path.replace(/^\//, '')

function LazyPage({ children }: { children: ReactNode }) {
  return <Suspense fallback={<LoadingScreen />}>{children}</Suspense>
}

export const router = createBrowserRouter([
  {
    path: '/',
    children: [
      { path: segment(paths.login), element: <LoginPage /> },
      {
        element: <RequireAdmin />,
        children: [
          {
            element: <AdminLayout />,
            children: [
              { index: true, element: <Navigate to={paths.analytics} replace /> },
              { path: segment(paths.orders), element: <OrdersPage /> },
              { path: 'orders/:orderId', element: <OrderDetailPage /> },
              {
                path: segment(paths.analytics),
                element: (
                  <LazyPage>
                    <AnalyticsPage />
                  </LazyPage>
                ),
              },
              {
                path: segment(paths.notifications),
                element: (
                  <LazyPage>
                    <NotificationsPage />
                  </LazyPage>
                ),
              },
              {
                element: <RequireRole role="admin" />,
                children: [
                  { path: segment(paths.users), element: <UsersPage /> },
                  {
                    path: segment(paths.recommendations),
                    element: (
                      <LazyPage>
                        <RecommendationsPage />
                      </LazyPage>
                    ),
                  },
                ],
              },
              { path: 'catalog', element: <RedirectToCatalogFilament /> },
              { path: 'products', element: <RedirectToCatalogFilament /> },
              { path: 'categories', element: <RedirectToCatalogFilament /> },
              { path: 'stores', element: <RedirectToCatalogFilament /> },
              { path: '*', element: <NotFoundPage /> },
            ],
          },
        ],
      },
    ],
  },
])