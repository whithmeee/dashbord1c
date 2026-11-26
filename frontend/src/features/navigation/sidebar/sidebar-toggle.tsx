import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'

export function SidebarToggle({
  open,
  onToggle,
}: {
  open: boolean
  onToggle: () => void
}) {
  const label = open ? 'Свернуть боковую панель' : 'Развернуть боковую панель'

  return (
    <button
      id="sidebar-toggle"
      className="sidebar-toggle"
      type="button"
      onClick={onToggle}
      aria-label={label}
      title={label}
      aria-expanded={open}
      aria-controls="application-sidebar"
      data-testid="sidebar-toggle"
    >
      {open ? <PanelLeftClose size={20} /> : <PanelLeftOpen size={20} />}
    </button>
  )
}
