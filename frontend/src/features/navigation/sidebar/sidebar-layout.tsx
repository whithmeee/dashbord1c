import type { ReactNode } from 'react'
import './sidebar-layout.css'

export function SidebarLayout({
  open,
  children,
}: {
  open: boolean
  children: ReactNode
}) {
  return (
    <div
      id="application-sidebar"
      className="sidebar-slot"
      data-open={open}
      data-testid="sidebar-slot"
    >
      {children}
    </div>
  )
}
