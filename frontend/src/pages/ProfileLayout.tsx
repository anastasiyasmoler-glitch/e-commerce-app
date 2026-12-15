import { LogOut, Package, Sparkles, User } from 'lucide-react'
import { NavLink, Outlet, Link } from 'react-router-dom'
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
import { Button } from '@/components/ui/button'
import { Container } from '@/components/ui/container'
import { Separator } from '@/components/ui/separator'
import { cn } from '@/lib/utils'

function profileNavClass({ isActive }: { isActive: boolean }) {
  return cn(
    'flex h-8 w-full min-w-0 items-center justify-start gap-1.5 rounded-lg px-2.5 text-left text-sm font-medium',
    isActive ? 'bg-secondary text-secondary-foreground' : 'hover:bg-brand-soft hover:text-brand',
  )
}

export function ProfileLayout() {
  const profile = useProfile()
  const logout = useLogout()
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
    <Container className="pb-4">
      <Breadcrumb className="mt-6">
        <BreadcrumbList>
          <BreadcrumbItem>
            <BreadcrumbLink asChild>
              <Link to={paths.home}>Home</Link>
            </BreadcrumbLink>
          </BreadcrumbItem>
          <BreadcrumbSeparator />
          <BreadcrumbItem>
            <BreadcrumbPage>Profile</BreadcrumbPage>
          </BreadcrumbItem>
        </BreadcrumbList>
      </Breadcrumb>

      <div className="mt-4 flex flex-col items-stretch gap-8 md:flex-row md:items-start md:gap-10">
        <aside className="w-full shrink-0 md:sticky md:top-[88px] md:w-[260px] md:min-w-[260px] md:max-w-[260px] md:self-start">
          <h1 className="mb-4 font-display text-[36px] font-medium tracking-[-0.02em]">Profile</h1>
          <nav className="flex w-[260px] max-w-full flex-col gap-1">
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
              className="w-full justify-start"
              onClick={() => void logout.mutateAsync()}
              disabled={logout.isPending}
            >
              <LogOut /> Sign out
            </Button>
          </nav>
        </aside>

        <div className="min-w-0 flex-1">
          <Outlet />
        </div>
      </div>
    </Container>
  )
}