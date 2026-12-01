import type { ReactNode } from 'react'
import type { LucideIcon } from 'lucide-react'

export function AutomationCard({ title, icon: Icon, children }: {
  title: string
  icon: LucideIcon
  children: ReactNode
}) {
  return (
    <section className="automation-card">
      <header className="automation-card-heading">
        <span className="automation-card-icon"><Icon size={18} aria-hidden="true" /></span>
        <h2>{title}</h2>
      </header>
      {children}
    </section>
  )
}
