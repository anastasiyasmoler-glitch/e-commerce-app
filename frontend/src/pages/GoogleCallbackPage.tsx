import { Link } from 'react-router-dom'
import { Container } from '@/components/ui/container'
import { PageLoading } from '@/components/ui/loading-screen'
import { useGoogleCallbackPage } from '@/hooks/useGoogleCallbackPage'
import { paths } from '@/paths'

export function GoogleCallbackPage() {
  const callback = useGoogleCallbackPage()

  if (callback.status === 'working') {
    return <PageLoading label="Signing you in…" />
  }

  return (
    <Container className="py-20 text-center">
      <h1 className="font-display text-[28px] font-medium">Google sign-in failed</h1>
      <p className="mt-2 text-[15px] text-muted">{callback.errorMessage}</p>
      <Link to={paths.home} className="mt-6 inline-block text-brand hover:underline">
        Back to home
      </Link>
    </Container>
  )
}