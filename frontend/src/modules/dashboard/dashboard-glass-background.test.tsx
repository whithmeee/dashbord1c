import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { DashboardGlassBackground } from './dashboard-glass-background'

describe('dashboard liquid glass background', () => {
  it('renders a dotted glass surface behind the dashboard content', () => {
    const markup = renderToStaticMarkup(<DashboardGlassBackground />)

    expect(markup).toContain('dashboard-dotted-grid')
    expect(markup).toContain('dashboard-glass-surface')
    expect(markup).toContain('dashboard-glass-shadow')
    expect(markup).toContain('<pattern')
  })
})
