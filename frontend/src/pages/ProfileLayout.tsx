import { LogOut, Package, Sparkles, User } from 'lucide-react'
import { NavLink, Outlet, Link, useLocation } from 'react-router-dom'
import { useLogout } from '@/hooks/useLogout'
import { useProfile } from '@/hooks/useProfile'
import { paths } from '@/paths'
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb'
import { Button, buttonVariants } from '@/components/ui/button'
import { Container } from '@/components/ui/container'
import { ContentLoader } from '@/components/ui/loading-screen'
import { Separator } from '@/components/ui/separator'
import { cn } from '@/lib/utils'

function profileNavClass({ isActive }: { isActive: boolean }) {
  return cn(buttonVariants({ variant: isActive ? 'secondary' : 'ghost' }), 'justify-start')
}

export function ProfileLayout() {
  const profile = useProfile()
  const logout = useLogout()
  const location = useLocation()
  const ordersSection = location.pathname.startsWith(paths.orders)
  const profileLoading = profile.isPending || profile.isLoading

  if (profile.isError || (!profileLoading && !profile.data)) {
    return (
      <Container className="py-20 text-center">
        <h1 className="font-display text-[28px] font-medium">Profile could not be loaded</h1>
        <p className="mt-2 text-[15px] text-muted">Please sign in again or try later.</p>
      </Container>
    )
  }

  return (
    <Container className="py-8">
      <Breadcrumb className="mb-4">
        <BreadcrumbList>
          <BreadcrumbItem>
            <BreadcrumbLink asChild>
              <Link to={paths.home}>Home</Link>
            </BreadcrumbLink>
          </BreadcrumbItem>
          <BreadcrumbSeparator />
          <BreadcrumbItem>
            {ordersSection ? (
              <BreadcrumbLink asChild>
                <Link to={paths.profile}>Profile</Link>
              </BreadcrumbLink>
            ) : (
              <BreadcrumbPage>Profile</BreadcrumbPage>
            )}
          </BreadcrumbItem>
          {ordersSection ? (
            <>
              <BreadcrumbSeparator />
              <BreadcrumbItem>
                <BreadcrumbPage>My orders</BreadcrumbPage>
              </BreadcrumbItem>
            </>
          ) : null}
        </BreadcrumbList>
      </Breadcrumb>
      <div className="mb-8">
        <h1 className="font-display text-[36px] font-medium">Profile</h1>
      </div>
      <div className="grid gap-10 lg:grid-cols-[240px_1fr]">
        <nav className="flex flex-col gap-1">
          <NavLink to={paths.profile} end className={profileNavClass}>
            <User /> Profile
          </NavLink>
          <NavLink to={paths.orders} className={profileNavClass}>
            <Package /> My orders
          </NavLink>
          <NavLink to={paths.assistant} className={profileNavClass}>
            <Sparkles /> AI Assistant
          </NavLink>
          <Separator className="my-2" />
          <Button
            type="button"
            variant="ghost"
            className="justify-start"
            onClick={() => void logout.mutateAsync()}
            disabled={logout.isPending}
          >
            <LogOut /> Sign out
          </Button>
        </nav>
        {profileLoading ? <ContentLoader label="Loading profile…" /> : <Outlet />}
      </div>
    </Container>
  )
}