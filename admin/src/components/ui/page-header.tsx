import type { ReactNode } from 'react'

type PageHeaderProps = {
  title: string
  subtitle?: string
  actions?: ReactNode
}

export function PageHeader({ title, subtitle, actions }: PageHeaderProps) {
  return (
    <div className="admin-header">
      <div>
        <h1 className="admin-title">{title}</h1>
        {subtitle ? (
          <p className="muted" style={{ marginTop: 'var(--space-1)' }}>
            {subtitle}
          </p>
        ) : null}
      </div>
      {actions ? <div className="admin-actions">{actions}</div> : null}
    </div>
  )
}
