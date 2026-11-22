import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { DashboardGlassBackground } from './dashboard-glass-background'

describe('dashboard liquid glass background', () => {
  it('renders one decorative surface behind the dashboard content', () => {
    const markup = renderToStaticMarkup(<DashboardGlassBackground />)

    expect(markup).toContain('dashboard-glass-wall')
    expect(markup).toContain('dashboard-glass-light')
    expect(markup).not.toContain('<svg')
  })
})
