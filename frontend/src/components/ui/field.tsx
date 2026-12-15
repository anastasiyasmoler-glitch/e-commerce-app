import { cn } from '@/lib/utils'
import type { ComponentProps } from 'react'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

type FieldProps = ComponentProps<typeof Input> & {
  label: string
  error?: string
  hint?: string
}

export function Field({ id, label, error, hint, className, ...props }: FieldProps) {
  return (
    <div className="mb-4 grid gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} aria-invalid={Boolean(error)} className={cn(className)} {...props} />
      {hint && !error ? (
        <p className="text-[13px] text-muted-foreground">{hint}</p>
      ) : null}
      {error ? <p className="text-[13px] text-destructive">{error}</p> : null}
    </div>
  )
}
