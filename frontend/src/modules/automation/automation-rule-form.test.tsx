import { renderToStaticMarkup } from 'react-dom/server'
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
  expect(html).toContain('<button type="submit">Сохранить и проверить</button>')
})
