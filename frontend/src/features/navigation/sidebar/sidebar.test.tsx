import { act, create } from 'react-test-renderer'
import { expect, it } from 'vitest'
import { Sidebar } from './sidebar'
import { SidebarLayout } from './sidebar-layout'
import { useSidebar } from './use-sidebar'

function Navigation({ allSections = false, granted = 'finance' }: { allSections?: boolean; granted?: string }) {
  const controller = useSidebar((section) => allSections || section === granted)

  return (
    <SidebarLayout open={controller.isSidebarOpen}>
      <Sidebar controller={controller} onLogout={async () => undefined} />
    </SidebarLayout>
  )
}

it('attaches the five AI badges to the section icons in both sidebar modes', () => {
  const view = create(<Navigation allSections />)
  const badges = (section: string) => view.root.findByProps({ 'data-testid': `navigation-${section}` })
    .findAll((element) => element.type === 'span' && element.props.className === 'sidebar-ai-badge')
  const aiSections = ['chat', 'dashboards', 'documents', 'automation', 'agents']
  const standardSections = ['cabinet', 'data-quality', 'month-close', 'receivables', 'payables', 'security']

  try {
    for (const section of aiSections) {
      expect(badges(section)).toHaveLength(1)
      expect(badges(section)[0].parent?.props.className).toBe('sidebar-navigation-icon')
      expect(badges(section)[0].parent?.props['aria-hidden']).toBe(true)
    }
    for (const section of standardSections) {
      expect(badges(section)).toHaveLength(0)
    }

    act(() => view.root.findByProps({ 'data-testid': 'sidebar-toggle' }).props.onClick())
    expect(view.root.findByProps({ 'data-testid': 'sidebar-slot' }).props['data-open']).toBe(false)
    for (const section of aiSections) {
      expect(badges(section)).toHaveLength(1)
    }
  } finally {
    act(() => view.unmount())
  }
})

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

it('gives automation and agents independent access and keeps security available', () => {
  const view = create(<Navigation granted="automation" />)
  const buttons = (section: string) => view.root.findAllByProps({ 'data-testid': 'navigation-' + section })

  try {
    expect(buttons('automation')).toHaveLength(1)
    expect(buttons('receivables')).toHaveLength(0)
    expect(buttons('agents')).toHaveLength(0)
    expect(buttons('security')).toHaveLength(1)

    act(() => view.update(<Navigation granted="agents" />))
    expect(buttons('automation')).toHaveLength(0)
    expect(buttons('agents')).toHaveLength(1)
  } finally {
    act(() => view.unmount())
  }
})

it('offers payables only together with the payables section', () => {
  const view = create(<Navigation granted="payables" />)
  const buttons = (section: string) => view.root.findAllByProps({ 'data-testid': 'navigation-' + section })

  try {
    expect(buttons('payables')).toHaveLength(1)
    expect(buttons('receivables')).toHaveLength(0)

    act(() => view.update(<Navigation granted="receivables" />))
    expect(buttons('payables')).toHaveLength(0)
    expect(buttons('receivables')).toHaveLength(1)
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
