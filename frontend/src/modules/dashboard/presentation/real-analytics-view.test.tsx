import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import type { SalesReport } from '../domain/financial-sales'
import { AnalyticsCatalog, AnalyticsOverview } from './financial-sales-page'

const report: SalesReport = {
  integrationId: 7,
  availablePeriod: { to: '2025-08-31' },
  period: { from: '2025-03-01', to: '2025-08-31' },
  financialStatus: 'available',
  financialStatusCode: null,
  money: { currencyKey: 'rub', currency: 'руб.', currencyStatus: 'separated_by_document_currency', amountScale: null, unit: 'odata_document_amount' },
  currencies: [{ key: 'rub', name: 'руб.', documentCount: 2 }],
  metrics: { salesDocuments: 2, customers: 2, organizations: 1 },
  monthly: [{ period: '2025-08', amount: 300.31, documentCount: 2 }],
  customers: [{ key: 'buyer', name: 'Альфа', amount: 300.31, documentCount: 2 }],
  organizations: [{ key: 'org', name: 'Организация', amount: 300.31, documentCount: 2 }],
  receipts: [{ period: '2025-08', amount: 75.25, documentCount: 1 }],
  payments: [{ period: '2025-08', amount: 25.05, documentCount: 1 }],
  totalAmount: 300.31,
}

describe('real analytics presentation', () => {
  it('renders the overview only from the real report contract', () => {
    const markup = renderToStaticMarkup(<AnalyticsOverview report={report} />)
    expect(markup).toContain('Проведено реализаций')
    expect(markup).toContain('Сумма документов в выбранной валюте')
    expect(markup).toContain('Суммы реализаций по покупателям')
    expect(markup).not.toContain('Демонстрационные данные')
    expect(markup).not.toContain('Долг топ-5')
    expect(markup).not.toContain('общий долг')
    expect(markup).toContain('Подробнее о сумме реализаций')
    expect(markup).toContain('Подробнее о проведённых реализациях')
    expect(markup).toContain('Подробнее о покупателях')
    expect(markup).toContain('Подробнее об организациях')
  })

  it('keeps the overview compact and preserves every buyer and the selected currency in details', () => {
    const customers = Array.from({ length: 6 }, (_, index) => ({
      key: `buyer-${index + 1}`,
      name: `Покупатель ${index + 1}`,
      amount: 300.31 - index,
      documentCount: 1,
    }))
    const markup = renderToStaticMarkup(<AnalyticsOverview report={{
      ...report,
      customers,
      money: { ...report.money, currency: 'USD' },
    }} />)

    expect(markup.match(/data-slot="chart"/g)).toHaveLength(2)
    expect(markup).toContain('Топ-5 из 6 · USD')
    expect(markup).toContain('<th scope="row">Покупатель 6</th>')
    expect(markup).toContain('295,31 USD')
    expect(markup).not.toContain('₽')
  })

  it('renders only confirmed real reports in the all-reports view', () => {
    const markup = renderToStaticMarkup(<AnalyticsCatalog report={report} />)
    expect(markup.match(/data-slot="chart"/g)).toHaveLength(6)
    expect(markup).toContain('Поступления на расчётный счёт')
    expect(markup).toContain('Списания с расчётного счёта')
    expect(markup).toContain('Количество реализаций')
    expect(markup).toContain('<th scope="col">Количество</th>')
    expect(markup).not.toContain('Финансовый результат')
  })
})
