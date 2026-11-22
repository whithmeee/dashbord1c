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
    expect(sourceCss).not.toContain('--brand-')
    const shellRule = appCss.match(/\.application-shell\s*{[^}]*}/s)?.[0] ?? ''

    expect(shellRule).not.toMatch(/\n\s+--app-/)
  })

  it('keeps dashboard surfaces translucent over one blurred background', () => {
    expect(glassCss).toContain('backdrop-filter: blur(24px)')
    expect(glassCss).toContain('rgba(255, 255, 255, 0.48)')
    expect(glassCss).not.toContain('url(\'#dashboard-liquid-glass-filter\')')
  })
})
