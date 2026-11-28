import { useState } from 'react'
import { LayoutGroup, motion } from 'motion/react'
import { LogOut, Sparkle } from 'lucide-react'
import { useInterfaceMotion } from '../../../shared/motion/use-interface-motion'
import { OsminogLogo } from '../../../shared/brand/osminog-logo'
import { AnimatedThemeToggler } from '../../../shared/ui/animated-theme-toggler'
import { SidebarToggle } from './sidebar-toggle'
import type { SidebarController } from './use-sidebar'
import './sidebar.css'
import './sidebar-navigation.css'
import './sidebar-motion.css'

type SidebarProps = {
  controller: SidebarController
  onLogout: () => Promise<void>
  logoutError?: string
}

export function Sidebar({ controller, onLogout, logoutError }: SidebarProps) {
  const { movement, reducedMotion } = useInterfaceMotion()
  const [loggingOut, setLoggingOut] = useState(false)
  const { isSidebarOpen } = controller
  const logoutLabel = loggingOut ? 'Выходим…' : 'Выйти'

  async function logout() {
    if (loggingOut) {
      return
    }
    setLoggingOut(true)
    await onLogout().catch(() => undefined)
    setLoggingOut(false)
  }

  return (
    <aside className="sidebar">
      <div className="sidebar-brand">
        <OsminogLogo size={192} />
        <SidebarToggle open={isSidebarOpen} onToggle={controller.toggleSidebar} />
      </div>

      <LayoutGroup id="sidebar">
        <nav className="sidebar-navigation" aria-label="Основная навигация">
          {controller.visibleSections.map(({ id, label, icon: Icon, ai }) => (
            <button
              className="sidebar-navigation-item"
              type="button"
              aria-label={label}
              title={isSidebarOpen ? undefined : label}
              aria-current={controller.isSectionActive(id) ? 'page' : undefined}
              onClick={() => controller.selectSection(id)}
              key={id}
              data-testid={`navigation-${id}`}
            >
              {controller.isSectionActive(id) && (
                <motion.span
                  className="sidebar-selection"
                  layoutId="selection"
                  transition={movement}
                  aria-hidden="true"
                />
              )}
              <motion.span
                className="sidebar-navigation-icon"
                aria-hidden={true}
                animate={{ transform: controller.isSectionActive(id) && !reducedMotion ? 'scale(1.04)' : 'scale(1)' }}
                transition={movement}
              >
                <Icon size={24} strokeWidth={2.6} />
                {id === 'automation' && <Sparkle className="sidebar-navigation-sparkle" size={9} strokeWidth={2.8} />}
                {ai && <span className="sidebar-ai-badge">AI</span>}
              </motion.span>
              <span className="sidebar-navigation-label">{label}</span>
              <span className="sidebar-active-dot" />
            </button>
          ))}
        </nav>
      </LayoutGroup>
      <div className="sidebar-footer">
        <div className="sidebar-footer-actions">
          <AnimatedThemeToggler />
          <button
            className="sidebar-logout"
            type="button"
            aria-label={logoutLabel}
            title={logoutLabel}
            disabled={loggingOut}
            onClick={logout}
            data-testid="logout"
          >
            <LogOut size={18} aria-hidden="true" />
          </button>
        </div>
        {logoutError && <p className="sidebar-logout-error" role="alert">{logoutError}</p>}
      </div>
    </aside>
  )
}
