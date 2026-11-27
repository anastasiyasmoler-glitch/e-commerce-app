import { getAccessToken } from '@/api/http'

const gatewayUrl = (import.meta.env.VITE_AUTH_URL as string | undefined) ?? 'https://localhost'

const catalogAdminPath = '/catalog-admin'

/** Gateway URL for Catalog Filament (no JWT in the query string). */
export function buildCatalogAdminUrl(): string {
  return `${gatewayUrl}${catalogAdminPath}`
}

/**
 * Open Catalog Filament on the gateway. Uses Authorization (not ?token=) via a priming POST
 * so access tokens do not land in nginx access logs.
 */
export async function openCatalogAdmin(): Promise<void> {
  const token = getAccessToken()
  if (!token) {
    window.location.assign(buildCatalogAdminUrl())
    return
  }

  const bootstrap = `${gatewayUrl}/api/catalog/catalog-admin/gateway-login`
  const response = await fetch(bootstrap, {
    method: 'POST',
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      Authorization: `Bearer ${token}`,
    },
  })

  if (response.ok || response.redirected) {
    window.location.assign(buildCatalogAdminUrl())
    return
  }

  window.location.assign(buildCatalogAdminUrl())
}
