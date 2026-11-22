import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const sourceCss = readFileSync(new URL('../../index.css', import.meta.url), 'utf8')
const appCss = readFileSync(new URL('../../App.css', import.meta.url), 'utf8')
const glassCss = readFileSync(new URL('./dashboard-glass.css', import.meta.url), 'utf8')

describe('dashboard theme', () => {
  it('uses one compact application palette without shell overrides', () => {
    expect(sourceCss).toContain('--color-background:')
    expect(sourceCss).toContain('--color-surface:')
    expect(sourceCss).toContain('--color-text:')
    expect(sourceCss).toContain('--color-muted:')
    expect(sourceCss).toContain('--color-border:')
    expect(sourceCss).toContain('--color-accent:')
    expect(sourceCss).toContain('--app-background: transparent;')
    expect(sourceCss).not.toContain('--brand-')
    const shellRule = appCss.match(/\.application-shell\s*{[^}]*}/s)?.[0] ?? ''

    expect(shellRule).not.toMatch(/\n\s+--app-/)
  })

  it('uses one dotted translucent surface for the dashboard background', () => {
    expect(glassCss).toContain('.dashboard-dotted-grid')
    expect(glassCss).toContain('backdrop-filter: blur(clamp(1px, 0.125em, 4px))')
    expect(glassCss).toMatch(/linear-gradient\(\s+-75deg/)
    expect(glassCss).toContain('inset 0 0.125em 0.125em rgba(0, 0, 0, 0.05)')
    expect(glassCss).toContain('conic-gradient(')
    expect(glassCss).toContain('mask-composite: exclude')
    expect(glassCss).not.toContain('.dashboard-workspace-glass :is(.dashboard-metric, .dashboard-report)')
    expect(glassCss).not.toContain('url(\'#dashboard-liquid-glass-filter\')')
  })
})
