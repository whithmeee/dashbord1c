import type { ReactNode } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it, vi } from 'vitest'
import { mapMonthCloseDetails } from '../domain/month-close-mapper'
import { monthCloseDetailsResponse, monthCloseTurnoverResponse } from '../testing/month-close-fixture'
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
        exportUrl={() => '/export'}
        onClose={() => undefined}
      />,
    )

    for (const value of ['ООО Север', 'ООО Поставки', 'USD', 'Отгружено', 'Оплачено', 'Разница', 'прошлых периодов']) {
      expect(html).toContain(value)
    }
  })
})

describe('month close document details actions', () => {
  const state = { status: 'success' as const, value: mapMonthCloseDetails(monthCloseDetailsResponse) }

  it('links every document to its card in 1C and offers the full list as a file', () => {
    const html = renderToStaticMarkup(
      <MonthCloseDetailsDialog state={state} title="Не проведены" exportUrl={(check) => `/api/export/${check}`} onClose={() => undefined} />,
    )

    expect(html).toContain('href="http://base.test/InfoBase/#e1cib/data/Document.ПоступлениеТоваровУслуг?ref=abc"')
    expect(html).toContain('target="_blank"')
    expect(html).toContain('rel="noopener noreferrer"')
    expect(html).toContain('Открыть в 1С')
    expect(html).toContain('href="/api/export/unposted"')
    expect(html).toContain('Скачать Excel')
  })

  it('shows no link for a document whose address in 1C cannot be built', () => {
    const withoutLink = mapMonthCloseDetails({
      ...monthCloseDetailsResponse,
      items: [{ ...monthCloseDetailsResponse.items[0], open_url: null }],
    })
    const html = renderToStaticMarkup(
      <MonthCloseDetailsDialog state={{ status: 'success', value: withoutLink }} title="Не проведены" exportUrl={() => '/export'} onClose={() => undefined} />,
    )

    expect(html).not.toContain('Открыть в 1С')
  })

  it('tells that the file holds more documents than the list shows', () => {
    const truncated = mapMonthCloseDetails({ ...monthCloseDetailsResponse, total: 350 })
    const html = renderToStaticMarkup(
      <MonthCloseDetailsDialog state={{ status: 'success', value: truncated }} title="Не проведены" exportUrl={() => '/export'} onClose={() => undefined} />,
    )

    expect(html).toContain('Показано 1 из 350, в файл попадут все.')
  })
})
