import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it, vi } from 'vitest'
import { Select } from './select'

describe('Select', () => {
  it('renders a shadcn-style combobox with form and disabled semantics', () => {
    const html = renderToStaticMarkup(
      <Select
        ariaLabel="Компания"
        disabled
        name="company_id"
        onValueChange={vi.fn()}
        options={[{ value: '7', label: 'Осминог' }]}
        placeholder="Выберите компанию"
        required
        value=""
      />,
    )

    expect(html).toContain('role="combobox"')
    expect(html).toContain('aria-label="Компания"')
    expect(html).toContain('disabled=""')
    expect(html).toContain('Выберите компанию')
    expect(html).toContain('name="company_id"')
  })
})
