import { Children } from 'react'
import { act, create } from 'react-test-renderer'
import { expect, it, vi } from 'vitest'
import { Select } from '../../shared/ui/select'
import { AutomationPage } from './automation-page'
import { useAutomation } from './use-automation'

vi.mock('../../shared/ui/select', () => ({ Select: () => null }))

vi.mock('./use-automation', () => ({
  useAutomation: vi.fn(() => ({
    workspace: {
      can_manage: true,
      integrations: [{ id: 1, name: 'База 1С' }],
      employees: [],
      rules: [],
      runs: [],
      tasks: { data: [] },
    },
    pending: new Set<number>(),
    page: 1,
  })),
}))

it('opens receivables from the catalog and returns to the list of sections', () => {
  const view = create(<AutomationPage />)

  try {
    expect(view.root.findByType('h1').children).toEqual(['Автоматизация'])
    expect(useAutomation).not.toHaveBeenCalled()

    act(() => view.root.findByProps({ className: 'automation-catalog' }).findAllByType('button')[0].props.onClick())

    expect(view.root.findByType('h1').children).toEqual(['Дебиторка'])
    expect(view.root.findAllByType('h2').map((heading) => heading.children[0])).toEqual([
      'Задачи по дебиторке', 'Новое правило по дебиторке', 'Правила', 'История запусков',
    ])

    const back = view.root.findAllByType('button').find((button) =>
      Children.toArray(button.props.children).includes(' Все подразделы'),
    )
    expect(back).toBeDefined()
    act(() => back?.props.onClick())

    expect(view.root.findByType('h1').children).toEqual(['Автоматизация'])
    act(() => view.root.findByProps({ className: 'automation-catalog' }).findAllByType('button')[1].props.onClick())

    expect(view.root.findByType('h1').children).toEqual(['Контроль данных'])
    expect(useAutomation).toHaveBeenLastCalledWith('data_quality')
    expect(view.root.findAllByType('h2').map((heading) => heading.children[0])).toContain('Новое правило контроля данных')
    const selects = view.root.findAllByType(Select)
    const condition = selects.find(({ props }) => props.name === 'condition')
    expect(condition?.props.options).toEqual([
      { value: 'primary', label: 'Неверный ИНН контрагента' },
      { value: 'alternate', label: 'Разобрать дубли контрагентов' },
    ])
    expect(selects.find(({ props }) => props.name === 'employee')?.props.value).toBe('owner')
    expect(view.root.findAllByProps({ name: 'amount' })).toHaveLength(0)
  } finally {
    act(() => view.unmount())
  }
})
