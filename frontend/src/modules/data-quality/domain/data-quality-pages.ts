import type { DataQualityIssue } from './data-quality'

export const ISSUES_PER_PAGE = 12

export type IssuePage = {
  readonly page: number
  readonly items: readonly DataQualityIssue[]
  readonly hasPrevious: boolean
  readonly hasNext: boolean
}

export function issuePage(issues: readonly DataQualityIssue[], requestedPage: number): IssuePage {
  const lastPage = Math.max(1, Math.ceil(issues.length / ISSUES_PER_PAGE))
  const page = Math.min(Math.max(requestedPage, 1), lastPage)
  const start = (page - 1) * ISSUES_PER_PAGE

  return {
    page,
    items: issues.slice(start, start + ISSUES_PER_PAGE),
    hasPrevious: page > 1,
    hasNext: page < lastPage,
  }
}
