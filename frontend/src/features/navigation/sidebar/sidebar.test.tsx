import { act, create } from 'react-test-renderer'
import { expect, it } from 'vitest'
import { Sidebar } from './sidebar'
import { SidebarLayout } from './sidebar-layout'
import { useSidebar } from './use-sidebar'

function Navigation() {
  const controller = useSidebar((section) => section === 'analytics')

  return (
    <SidebarLayout open={controller.isSidebarOpen}>
      <Sidebar controller={controller} onLogout={async () => undefined} />
    </SidebarLayout>
  )
}

it('keeps permitted sections navigable when the sidebar is collapsed', () => {
  const view = create(<Navigation />)
  const control = (testId: string) => view.root.findByProps({ 'data-testid': testId })

  try {
    act(() => control('sidebar-toggle').props.onClick())
    expect(control('sidebar-toggle').props['aria-expanded']).toBe(false)
    expect(control('sidebar-slot').props['aria-hidden']).toBeUndefined()
    expect(control('sidebar-slot').props.inert).toBeUndefined()
    expect(control('navigation-dashboards').props['aria-label']).toBe('Аналитика')
    expect(view.root.findAllByProps({ 'data-testid': 'navigation-documents' })).toEqual([])

    act(() => control('navigation-dashboards').props.onClick())
    expect(control('navigation-dashboards').props['aria-current']).toBe('page')
    expect(control('navigation-cabinet').props['aria-current']).toBeUndefined()
    expect(control('sidebar-toggle').props['aria-expanded']).toBe(false)

    act(() => control('sidebar-toggle').props.onClick())
    expect(control('sidebar-toggle').props['aria-expanded']).toBe(true)
    expect(control('navigation-dashboards').props['aria-current']).toBe('page')
  } finally {
    act(() => view.unmount())
  }
})

it('keeps icon-only footer actions named in both sidebar modes', () => {
  const view = create(<Navigation />)
  const logout = view.root.findByProps({ 'data-testid': 'logout' })
  const theme = view.root.findByProps({ 'data-testid': 'theme-toggle' })
  const toggle = view.root.findByProps({ 'data-testid': 'sidebar-toggle' })

  try {
    expect(logout.props.title).toBe('Выйти')
    expect(theme.props.title).toBe('Включить тёмную тему')
    expect(logout.findAllByType('span')).toEqual([])
    expect(theme.findAllByType('span')).toEqual([])

    act(() => toggle.props.onClick())
    expect(logout.props['aria-label']).toBe('Выйти')
    expect(theme.props['aria-label']).toBe('Включить тёмную тему')
  } finally {
    act(() => view.unmount())
  }
})
