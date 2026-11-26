import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { issuePage } from '../domain/data-quality-pages'
import { DataQualityReportView } from './data-quality-report-view'
import { DataQualityPager } from './data-quality-pager'
import type { DataQualityIssue, DataQualityReport } from '../domain/data-quality'

function issues(count: number): readonly DataQualityIssue[] {
  return Array.from({ length: count }, (_, index) => ({
    id: `issue-${index}`,
    rule: 'missing_inn',
    severity: 'critical',
    category: 'tax_details',
    entity: 'Catalog',
    objectId: String(index),
    title: `Контрагент ${index}`,
    message: 'Нет ИНН',
    fields: {},
  }))
}

function reportOf(count: number): DataQualityReport {
  return {
    summary: {
      integrationId: 1,
      checkedAt: '2026-11-12T10:00:00Z',
      totals: { critical: count, warning: 0, info: 0, checkedObjects: 100, issues: count },
      capabilities: { taxDetails: true, innValidation: true, kppValidation: true, legalType: true, contracts: true },
    },
    issues: issues(count),
  }
}

function view(count: number): string {
  return renderToStaticMarkup(
    <DataQualityReportView
      report={reportOf(count)}
      integrations={[{ id: 1, name: 'База 1С' }]}
      selectedIntegrationId={1}
      onSelect={() => undefined}
      onRefresh={() => undefined}
      onFix={() => Promise.resolve()}
    />,
  )
}

describe('data quality pager', () => {
  it('shows only the first twelve issues with a next button for a long list', () => {
    const html = view(30)

    expect(html.match(/data-quality-issue-card/g)).toHaveLength(12)
    expect(html).toContain('Страница 1')
    expect(html).toContain('Вперёд')
    expect(html).toContain('Контрагент 11')
    expect(html).not.toContain('Контрагент 12<')
  })

  it('has no pager when everything fits on one page', () => {
    expect(view(2)).not.toContain('data-quality-pager')
  })

  it('disables the unavailable direction', () => {
    const first = renderToStaticMarkup(<DataQualityPager page={issuePage(issues(30), 1)} onPage={() => undefined} />)
    const last = renderToStaticMarkup(<DataQualityPager page={issuePage(issues(30), 3)} onPage={() => undefined} />)

    expect(first).toMatch(/<button[^>]*disabled=""[^>]*>.*Назад/)
    expect(first).not.toMatch(/<button[^>]*disabled=""[^>]*>[^<]*(<svg.*?<\/svg>)?Вперёд/)
    expect(last).toMatch(/<button[^>]*disabled=""[^>]*>(<svg.*?<\/svg>)?Вперёд/)
    expect(last).toContain('Страница 3')
  })
})
