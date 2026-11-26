import { describe, expect, it } from 'vitest'
import type { DataQualityIssue } from './data-quality'
import { ISSUES_PER_PAGE, issuePage } from './data-quality-pages'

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

describe('data quality issue pages', () => {
  it('shows the first page of a long list with only a next page', () => {
    const page = issuePage(issues(ISSUES_PER_PAGE * 2 + 5), 1)

    expect(page.items).toHaveLength(ISSUES_PER_PAGE)
    expect(page.items[0].id).toBe('issue-0')
    expect(page).toMatchObject({ page: 1, hasPrevious: false, hasNext: true })
  })

  it('shows the remainder on the last page with only a previous page', () => {
    const page = issuePage(issues(ISSUES_PER_PAGE * 2 + 5), 3)

    expect(page.items.map((issue) => issue.id)).toEqual(
      Array.from({ length: 5 }, (_, index) => `issue-${ISSUES_PER_PAGE * 2 + index}`),
    )
    expect(page).toMatchObject({ page: 3, hasPrevious: true, hasNext: false })
  })

  it('moves back to the last existing page when issues were resolved away', () => {
    expect(issuePage(issues(ISSUES_PER_PAGE + 1), 5)).toMatchObject({ page: 2, hasNext: false })
    expect(issuePage(issues(ISSUES_PER_PAGE), 2)).toMatchObject({ page: 1, hasPrevious: false, hasNext: false })
  })

  it('has a single empty page when there are no issues', () => {
    expect(issuePage([], 1)).toEqual({ page: 1, items: [], hasPrevious: false, hasNext: false })
  })
})
