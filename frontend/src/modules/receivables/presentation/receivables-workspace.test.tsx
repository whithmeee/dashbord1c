import type { ReactNode } from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it, vi } from 'vitest'
import { mapReceivablesDetails, mapReceivablesSummary } from '../domain/receivables-mapper'
import { receivablesDetailsResponse, receivablesSummaryResponse } from '../testing/receivables-fixture'
import { ReceivablesWorkspace } from './receivables-workspace'

vi.mock('../../../shared/ui/dialog', () => ({
  Dialog: ({ children }: { children: ReactNode }) => <>{children}</>,
  DialogContent: ({ children }: { children: ReactNode }) => <>{children}</>,
}))

describe('receivables workspace', () => {
  it('renders debt totals with a breakdown entry point, paid share and receivables checks', () => {
    const html = renderToStaticMarkup(
      <ReceivablesWorkspace
        summary={mapReceivablesSummary({ ...receivablesSummaryResponse, snapshot_id: 'sample-snapshot' })}
        integrations={[{ id: 7, name: 'Бухгалтерия' }]}
        integrationId={7}
        month="2026-10"
        scanning={false}
        progress={100}
        details={{ status: 'idle' }}
        onIntegrationChange={() => undefined}
        onMonthChange={() => undefined}
        onScan={() => undefined}
        onOpenCheck={() => undefined}
        onCloseDetails={() => undefined}
      />,
    )

    expect(html).toContain('Контроль дебиторки')
    expect(html).toContain('Задолженность покупателей')
    expect(html).toContain('aria-haspopup="dialog"')
    expect(html).toContain('Расшифровка')
    expect(html).toContain('48%')
    expect(html).toContain('Нет оплаты за месяц')
    expect(html).toContain('Оплачено частично')
    expect(html).toContain('Месяц дебиторки')
  })

  it('shows the debt by age with a link to the Excel file', () => {
    const html = renderToStaticMarkup(
      <ReceivablesWorkspace
        summary={mapReceivablesSummary(receivablesSummaryResponse)}
        integrations={[{ id: 7, name: 'Бухгалтерия' }]}
        integrationId={7}
        month="2026-10"
        scanning={false}
        progress={100}
        details={{ status: 'idle' }}
        onIntegrationChange={() => undefined}
        onMonthChange={() => undefined}
        onScan={() => undefined}
        onOpenCheck={() => undefined}
        onCloseDetails={() => undefined}
      />,
    )

    expect(html).toContain('Возраст долга')
    expect(html).toContain('Свыше 90 дней')
    expect(html).toContain('/api/receivables/export?integration_id=7&amp;month=2026-10')
    expect(html).toContain('более давние долги здесь не видны')
  })

  it('offers the current check export and a link to the matching counterparty in 1C', () => {
    const openUrl = 'https://base.test/#e1cib/data/Catalog.Контрагенты?ref=example'
    const details = mapReceivablesDetails({
      ...receivablesDetailsResponse,
      total: 201,
      items: [{
        ...receivablesDetailsResponse.items[0],
        open_url: openUrl,
        settlement: { debt: 400.25, advance: 400.3, due: 0, as_of: '2026-10-31' },
      }],
    })
    const html = renderToStaticMarkup(
      <ReceivablesWorkspace
        summary={mapReceivablesSummary(receivablesSummaryResponse)}
        integrations={[{ id: 7, name: 'Бухгалтерия' }]}
        integrationId={7}
        month="2026-10"
        scanning={false}
        progress={100}
        details={{ status: 'success', value: details }}
        onIntegrationChange={() => undefined}
        onMonthChange={() => undefined}
        onScan={() => undefined}
        onOpenCheck={() => undefined}
        onCloseDetails={() => undefined}
      />,
    )

    expect(html).toContain('/api/receivables/checks/partial/export?integration_id=7&amp;month=2026-10')
    expect(html).toContain('Показано 1 из 201, в файл попадут все.')
    expect(html).toContain(`href="${openUrl}" target="_blank"`)
    expect(html).toContain('Открыть в 1С')
    expect(html).toContain('Незачтённый аванс')
    expect(html).toContain('К доплате после зачёта')
    expect(html).toContain('Требуется зачёт аванса')
  })
})
