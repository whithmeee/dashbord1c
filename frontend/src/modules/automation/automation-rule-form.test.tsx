import { renderToStaticMarkup } from 'react-dom/server'
import { act, create } from 'react-test-renderer'
import { expect, it } from 'vitest'
import { AutomationRuleForm } from './automation-rule-form'

it('offers the owner a trial run when the company has no employees', () => {
  const html = renderToStaticMarkup(
    <AutomationRuleForm
      integrations={[{ id: 1, name: 'База 1С' }]}
      employees={[]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  expect(html).toContain('<option value="owner" selected="">Назначить себе</option>')
  expect(html).toMatch(/<button type="submit"[^>]*>Сохранить и проверить<\/button>/)
})

it('offers duplicate detection in the documents section with the existing assignment controls', () => {
  const html = renderToStaticMarkup(
    <AutomationRuleForm
      kind="documents"
      integrations={[{ id: 1, name: 'База 1С' }]}
      employees={[{ id: 2, name: 'Бухгалтер' }]}
      disabled={false}
      onCreate={() => undefined}
    />,
  )

  expect(html).toContain('<option value="alternate">Загружен возможный дубль</option>')
  expect(html).toContain('<option value="owner" selected="">Назначить себе</option>')
  expect(html).toContain('<option value="2">Бухгалтер</option>')
  expect(html).not.toContain('name="amount"')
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
    expect(groups[1].findAll((element) => ['input', 'select'].includes(String(element.type))).map((field) => field.props.name))
      .toEqual(['frequency', 'time', 'timezone'])
    expect(groups[0].findByProps({ name: 'amount' }).props.type).toBe('number')
  } finally {
    act(() => view.unmount())
  }
})
