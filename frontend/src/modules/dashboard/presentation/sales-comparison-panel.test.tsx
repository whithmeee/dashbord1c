import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { mapSalesComparison } from '../domain/financial-sales-mapper'
import { ComparisonResults } from './sales-comparison-panel'

describe('sales comparison', () => {
  it('shows both periods and changes by buyer and product group', () => {
    const comparison = mapSalesComparison({
      status: 'available',
      current_period: { from: '2026-11-01', to: '2026-11-12' },
      previous_period: { from: '2026-10-20', to: '2026-10-31' },
      current_amount: '150.00',
      previous_amount: '100.00',
      change_amount: '50.00',
      change_percent: '50.00',
      buyers: {
        up: [{
          key: 'new', name: 'Новый покупатель', current_amount: '150.00', previous_amount: '0.00',
          change_amount: '150.00', change_percent: null,
        }],
        down: [],
      },
      product_groups: {
        up: [],
        down: [{
          key: 'group', name: 'Инструменты', current_amount: '0.00', previous_amount: '100.00',
          change_amount: '-100.00', change_percent: '-100.00',
        }],
      },
    })
    if (comparison.status !== 'available') throw new Error('Expected available comparison')

    const html = renderToStaticMarkup(<ComparisonResults comparison={comparison} currency="₽" />)

    expect(html).toContain('01.11.2026 — 12.11.2026')
    expect(html).toContain('20.10.2026 — 31.10.2026')
    expect(html).toContain('(+50%)')
    expect(html).toContain('Новый покупатель')
    expect(html).toContain('Инструменты')
    expect(html).toContain('(-100%)')
  })
})
