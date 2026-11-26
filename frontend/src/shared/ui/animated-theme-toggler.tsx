import { Moon, Sun } from 'lucide-react'
import { revealTheme } from '../theme/theme-reveal'
import { toggleTheme, useTheme } from '../theme/use-theme'
import './animated-theme-toggler.css'

export function AnimatedThemeToggler({ labeled = false }: { labeled?: boolean }) {
  const isDark = useTheme() === 'dark'
  const label = isDark ? 'Включить светлую тему' : 'Включить тёмную тему'
  const Icon = isDark ? Sun : Moon

  return (
    <button
      type="button"
      className="animated-theme-toggler"
      aria-label={label}
      title={labeled ? undefined : label}
      data-testid="theme-toggle"
      onClick={(event) => { void revealTheme(event.currentTarget, toggleTheme) }}
    >
      <Icon size={18} aria-hidden="true" />
      {labeled && <span>{isDark ? 'Светлая тема' : 'Тёмная тема'}</span>}
    </button>
  )
}
