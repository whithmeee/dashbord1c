import type { CounterpartyType, DataQualityCategory, DataQualityIssue, DataQualitySeverity } from '../domain/data-quality'

export type SeverityFilter = DataQualitySeverity | 'all'
export type CategoryFilter = DataQualityCategory | 'all'
export type LegalTypeFilter = CounterpartyType | 'unknown' | 'all'

export function filterDataQualityIssues(
  issues: readonly DataQualityIssue[],
  severity: SeverityFilter,
  category: CategoryFilter,
  legalType: LegalTypeFilter = 'all',
): readonly DataQualityIssue[] {
  return issues.filter((issue) =>
    (severity === 'all' || issue.severity === severity)
    && (category === 'all' || issue.category === category)
    && (legalType === 'all' || (issue.legalType ?? 'unknown') === legalType))
}
