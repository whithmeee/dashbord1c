import { act, create } from 'react-test-renderer'
import { expect, it, vi } from 'vitest'
import { Select } from '../../shared/ui/select'
import { AutomationRuleForm } from './automation-rule-form'

vi.mock('../../shared/ui/select', () => ({ Select: () => null }))
vi.mock('./automation-gateway', () => ({
  automationGateway: {
    orderStatuses: vi.fn().mockResolvedValue([{ id: 'ready', name: 'Готов' }]),
  },
}))

it('offers the owner a trial run when the company has no employees', () => {
  const view = create(
    <AutomationRuleForm
      integrations={[{ id: 1, name: 'База 1С' }]}
      employees={[]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  try {
    const assignee = view.root.findAllByType(Select).find(({ props }) => props.name === 'employee')
    const submit = view.root.findByProps({ type: 'submit' })
    expect(assignee?.props.ariaLabel).toBe('Ответственный')
    expect(assignee?.props.value).toBe('owner')
    expect(assignee?.props.options).toEqual([{ value: 'owner', label: 'Назначить себе' }])
    expect(submit.children).toEqual(['Сохранить и проверить'])
    expect(submit.props.disabled).toBe(false)
  } finally {
    act(() => view.unmount())
  }
})

it('offers duplicate detection and employee assignment through the shared select', () => {
  const view = create(
    <AutomationRuleForm
      kind="documents"
      integrations={[{ id: 1, name: 'База 1С' }]}
      employees={[{ id: 2, name: 'Бухгалтер' }]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  try {
    const selects = view.root.findAllByType(Select)
    const condition = selects.find(({ props }) => props.name === 'condition')
    const assignee = selects.find(({ props }) => props.name === 'employee')

    expect(condition?.props.options).toContainEqual({ value: 'alternate', label: 'Загружен возможный дубль' })
    expect(assignee?.props.value).toBe('owner')
    expect(assignee?.props.options).toEqual([
      { value: 'owner', label: 'Назначить себе' },
      { value: '2', label: 'Бухгалтер' },
    ])
    expect(view.root.findAllByProps({ name: 'amount' })).toHaveLength(0)
  } finally {
    act(() => view.unmount())
  }
})

it('keeps schedule controls in a separate labelled group from the rule conditions', () => {
  const view = create(
    <AutomationRuleForm
      integrations={[{ id: 1, name: 'База 1С' }]}
      employees={[]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  try {
    const groups = view.root.findAllByProps({ role: 'group' })
    expect(groups.map((group) => group.findByType('h3').children[0])).toEqual(['Параметры правила', 'Расписание'])
    expect(groups[1].findAll((element) => element.type === 'input' || element.type === Select).map((field) => field.props.name))
      .toEqual(['frequency', 'time', 'timezone'])
    expect(groups[0].findByProps({ name: 'amount' }).props.type).toBe('number')
  } finally {
    act(() => view.unmount())
  }
})

it('requires a new order status when the UNF integration changes', async () => {
  const view = create(
    <AutomationRuleForm
      kind="unf_orders"
      integrations={[{ id: 1, name: 'База 1С' }, { id: 2, name: 'Другая база 1С' }]}
      employees={[]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  try {
    await act(async () => {})

    const select = (name: string) => view.root.findAllByType(Select).find(({ props }) => props.name === name)
    const submit = view.root.findByProps({ type: 'submit' })
    expect(select('order_status')?.props.ariaLabel).toBe('Статус заказа')
    expect(select('order_status')?.props.required).toBe(true)
    expect(select('order_status')?.props.disabled).toBe(false)
    expect(submit.props.disabled).toBe(true)

    act(() => select('order_status')?.props.onValueChange('ready'))
    expect(submit.props.disabled).toBe(false)

    await act(async () => select('integration')?.props.onValueChange('2'))
    expect(select('order_status')?.props.value).toBe('')
    expect(submit.props.disabled).toBe(true)
  } finally {
    act(() => view.unmount())
  }
})
