import type { ReactNode } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it, vi } from 'vitest'
import type { PayablesQuery } from '../domain/payables'
import { mapPayablesReport } from '../domain/payables-mapper'
import { payablesReportResponse } from '../testing/payables-fixture'
import { PayablesWorkspace } from './payables-workspace'

vi.mock('../../../shared/ui/dialog', () => ({
  Dialog: ({ children }: { children: ReactNode }) => <>{children}</>,
  DialogContent: ({ children }: { children: ReactNode }) => <>{children}</>,
}))

const query: PayablesQuery = { integrationId: 7, date: '2026-11-30', search: '', sort: 'due', direction: 'desc', page: 1 }

function render(response: object = payablesReportResponse, scanning = false) {
  return renderToStaticMarkup(
    <PayablesWorkspace
      report={mapPayablesReport(response)}
      query={query}
      integrations={[{ id: 7, name: 'Управление нашей фирмой' }]}
      scanning={scanning}
      progress={40}
      onQueryChange={() => undefined}
      onRefresh={() => undefined}
    />,
  )
}

describe('payables workspace', () => {
  it('shows the amount to pay, the original debt and the advance apart', () => {
    const html = render()

    expect(html).toContain('Контроль кредиторки')
    expect(html).toContain('Долг по данным 1С')
    expect(html).toContain('Выданный аванс')
    expect(html).toContain('К оплате после возможного зачёта аванса')
    expect(html).toContain('350,00')
    expect(html).toContain('300,00')
  })

  it('shows every term bucket and the amount without a confirmed term', () => {
    const html = render()

    for (const label of ['Просрочено', 'К оплате на дату отчёта', 'Предстоит оплатить', 'Без подтверждённого срока']) {
      expect(html).toContain(label)
    }
    expect(html).toContain('Дата счёта или накладной срок не заменяет')
  })

  it('names the limitation when 1C did not return the terms or read the data partially', () => {
    const html = render({ ...payablesReportResponse, terms_available: false })

    expect(html).toContain('сроки оплаты подтвердить не удалось')
    expect(html).toContain('Часть документов 1С не прочиталась')
  })

  it('offers the organization filter only when the base has several organizations', () => {
    expect(render()).toContain('aria-label="Организация"')
    expect(render({ ...payablesReportResponse, organizations: [{ id: 'org-1', name: 'ООО Первая' }] })).not.toContain('aria-label="Организация"')
  })

  it('lists suppliers with sortable columns, the selection total and the Excel link', () => {
    const html = render()

    expect(html).toContain('ООО Поставщик')
    expect(html).toContain('ИП Иванов')
    expect(html).toContain('aria-sort="descending"')
    expect(html).toContain('Итого по выборке')
    expect(html).toContain('Скачать Excel')
    expect(html).toContain('/api/payables/export?integration_id=7')
    expect(html).toContain('aria-label="Поиск поставщика"')
  })

  it('shows the refresh progress while the report is being read again', () => {
    expect(render(payablesReportResponse, true)).toContain('Обновляем 40%')
  })

  it('says so when no supplier has a debt', () => {
    const html = render({ ...payablesReportResponse, total: 0, items: [] })

    expect(html).toContain('Поставщиков нет')
    expect(html).not.toContain('Итого по выборке')
  })
})
