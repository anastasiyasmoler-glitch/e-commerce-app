import { getAccessToken } from '@/api/http'

const gatewayUrl = (import.meta.env.VITE_AUTH_URL as string | undefined) ?? 'https://localhost'

const catalogAdminPath = '/catalog-admin'

/** Gateway URL for Catalog Filament (no JWT in the query string). */
export function buildCatalogAdminUrl(): string {
  return `${gatewayUrl}${catalogAdminPath}`
}

/**
 * Open Catalog Filament on the gateway. Top-level POST so the session cookie is first-party
 * (fetch from :5174 cannot store a cookie for https://localhost). Gateway access logs use $uri
 * without the query string.
 */
export function openCatalogAdmin(): void {
  const token = getAccessToken()
  if (!token) {
    window.location.assign(buildCatalogAdminUrl())
    return
  }

  const bootstrap = `${gatewayUrl}/api/catalog/catalog-admin/gateway-login`
  const form = document.createElement('form')
  form.method = 'POST'
  form.action = `${bootstrap}?token=${encodeURIComponent(token)}`
  form.style.display = 'none'
  document.body.appendChild(form)
  form.submit()
}
