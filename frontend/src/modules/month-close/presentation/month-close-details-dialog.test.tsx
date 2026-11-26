import type { ReactNode } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it, vi } from 'vitest'
import { mapMonthCloseDetails } from '../domain/month-close-mapper'
import { monthCloseTurnoverResponse } from '../testing/month-close-fixture'
import { MonthCloseChecks } from './month-close-checks'
import { MonthCloseDetailsDialog } from './month-close-details-dialog'

vi.mock('../../../shared/ui/dialog', () => ({
  Dialog: ({ children }: { children: ReactNode }) => <>{children}</>,
  DialogContent: ({ children, description }: { children: ReactNode; description: string }) => <>{description}{children}</>,
}))

describe('month close turnover details', () => {
  it('labels the turnover card in groups', () => {
    const html = renderToStaticMarkup(
      <MonthCloseChecks
        checks={[{ key: 'unpaid_sales', label: 'Неоплаченные реализации', count: 2, status: 'warning' }]}
        onOpen={() => undefined}
      />,
    )

    expect(html).toContain('Неоплаченные реализации')
    expect(html).toContain('Групп к проверке: 2')
  })

  it('shows the company, buyer, currency, amounts and month-end limitation', () => {
    const html = renderToStaticMarkup(
      <MonthCloseDetailsDialog
        state={{ status: 'success', value: mapMonthCloseDetails(monthCloseTurnoverResponse) }}
        title="Неоплаченные реализации"
        onClose={() => undefined}
      />,
    )

    for (const value of ['ООО Север', 'ООО Поставки', 'USD', 'Отгружено', 'Оплачено', 'Разница', 'прошлых периодов']) {
      expect(html).toContain(value)
    }
  })
})
