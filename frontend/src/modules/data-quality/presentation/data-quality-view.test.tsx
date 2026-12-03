import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { filterDataQualityIssues } from './data-quality-filter'
import { DataQualityReportView } from './data-quality-report-view'
import type { DataQualityReport } from '../domain/data-quality'

const counterpartyUrl = 'https://base.test/demo/#e1cib/data/Catalog.Контрагенты?ref=a49baa6d27756d1011f116c900000002'

const report: DataQualityReport = {
  summary: {
    integrationId: 1,
    checkedAt: '2026-11-12T10:00:00Z',
    totals: { critical: 1, warning: 1, info: 0, checkedObjects: 10, issues: 2 },
    capabilities: { taxDetails: true, innValidation: true, kppValidation: true, legalType: true, contracts: true },
  },
  issues: [
    { id: 'a', rule: 'missing_inn', severity: 'critical', category: 'tax_details', entity: 'Catalog', objectId: '1', title: 'Альфа', message: 'Нет ИНН', fields: {}, openUrl: counterpartyUrl, legalType: 'legal' },
    { id: 'b', rule: 'missing_contract', severity: 'warning', category: 'contracts', entity: 'Catalog', objectId: '2', title: 'Бета', message: 'Нет договора', fields: {}, legalType: 'entrepreneur' },
  ],
}

describe('data quality report view', () => {
  it('renders summary, filters and concrete issues', () => {
    const html = renderToStaticMarkup(<DataQualityReportView report={report} integrations={[{ id: 1, name: 'База 1С' }]} selectedIntegrationId={1} onSelect={() => undefined} onRefresh={() => undefined} onFix={() => Promise.resolve()} />)

    expect(html).toContain('Критические')
    expect(html).toContain('Проверено объектов')
    expect(html).toContain('Альфа')
    expect(html).toContain('Нет ИНН')
    expect(html).toContain('Все категории')
    expect(html).toContain('aria-label="Тип контрагента"')
    expect(html.match(/role="combobox"/g)).toHaveLength(4)
    expect(html).toContain('data-quality-issue-grid')
    expect(html.match(/data-quality-issue-card/g)).toHaveLength(2)
    expect(html).toContain(`href="${counterpartyUrl}" target="_blank"`)
    expect(html).toContain('aria-label="Открыть в 1С: Альфа"')
    expect(html).toContain('aria-label="Скопировать ссылку для открытой 1С"')
    expect(html).toContain('</button><div class="data-quality-issue-actions"><span class="onec-link-group"><a class="data-quality-open-link"')
    expect(html.match(/class="data-quality-open-link"/g)).toHaveLength(1)
  })

  it('labels a similar name separately from a confirmed duplicate on the card', () => {
    const issues = [
      { ...report.issues[0], rule: 'similar_name', category: 'duplicates' as const, severity: 'info' as const },
      { ...report.issues[1], rule: 'duplicate_inn', category: 'duplicates' as const },
    ]
    const html = renderToStaticMarkup(<DataQualityReportView report={{ ...report, issues }} integrations={[{ id: 1, name: 'База 1С' }]} selectedIntegrationId={1} onSelect={() => undefined} onRefresh={() => undefined} onFix={() => Promise.resolve()} />)

    expect(html).toContain('class="data-quality-category">Похожее название<')
    expect(html).toContain('class="data-quality-category">Дубли<')
  })

  it('combines counterparty type with severity and category', () => {
    expect(filterDataQualityIssues(report.issues, 'warning', 'contracts')).toEqual([report.issues[1]])
    expect(filterDataQualityIssues(report.issues, 'warning', 'contracts', 'entrepreneur')).toEqual([report.issues[1]])
    expect(filterDataQualityIssues(report.issues, 'warning', 'contracts', 'legal')).toEqual([])
    expect(filterDataQualityIssues(report.issues, 'all', 'all', 'legal')).toEqual([report.issues[0]])
    expect(filterDataQualityIssues(report.issues, 'all', 'all')).toEqual(report.issues)
  })
})
