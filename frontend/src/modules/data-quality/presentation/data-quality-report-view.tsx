import { OneCLink } from '../../../shared/ui/onec-link'
import { useEffect, useRef, useState } from 'react'
import { AlertTriangle, ChevronRight, CircleAlert, Database, ExternalLink, RefreshCw, ScanSearch } from 'lucide-react'
import { Select } from '../../../shared/ui/select'
import type { DataQualityIssue, DataQualityReport } from '../domain/data-quality'
import { issuePage } from '../domain/data-quality-pages'
import { resolutionOf, type CounterpartyChange } from '../domain/data-quality-resolution'
import { filterDataQualityIssues, type CategoryFilter, type LegalTypeFilter, type SeverityFilter } from './data-quality-filter'
import { DataQualityHint } from './data-quality-hint'
import { DataQualityIssueDialog } from './data-quality-issue-dialog'
import { DataQualityPager } from './data-quality-pager'
import { categoryLabels, ruleLabels, severityLabels } from './data-quality-labels'

type IntegrationOption = { readonly id: number; readonly name: string }

const severityOptions = [
  { value: 'all', label: 'Все уровни' },
  { value: 'critical', label: 'Критические' },
  { value: 'warning', label: 'Предупреждения' },
  { value: 'info', label: 'Информация' },
] as const

const categoryOptions = [
  { value: 'all', label: 'Все категории' },
  ...Object.entries(categoryLabels).map(([value, label]) => ({ value, label })),
]

const legalTypeOptions = [
  { value: 'all', label: 'Все типы' },
  { value: 'legal', label: 'Юридические лица' },
  { value: 'entrepreneur', label: 'ИП' },
  { value: 'person', label: 'Физические лица' },
  { value: 'other', label: 'Прочие' },
  { value: 'unknown', label: 'Тип не указан' },
] as const

export function DataQualityReportView({ report, integrations, selectedIntegrationId, onSelect, onRefresh, onFix }: {
  report: DataQualityReport
  integrations: readonly IntegrationOption[]
  selectedIntegrationId: number
  onSelect: (id: number) => void
  onRefresh: () => void
  onFix: (objectId: string, change: CounterpartyChange) => Promise<void>
}) {
  const [severity, setSeverity] = useState<SeverityFilter>('all')
  const [category, setCategory] = useState<CategoryFilter>('all')
  const [legalType, setLegalType] = useState<LegalTypeFilter>('all')
  const [selectedIssue, setSelectedIssue] = useState<DataQualityIssue>()
  const [requestedPage, setRequestedPage] = useState(1)
  const listTop = useRef<HTMLDivElement>(null)
  const issues = filterDataQualityIssues(report.issues, severity, category, legalType)
  const page = issuePage(issues, requestedPage)

  useEffect(() => setRequestedPage(1), [selectedIntegrationId])

  function filterBy<T>(set: (value: T) => void, value: T) {
    set(value)
    setRequestedPage(1)
  }

  function goTo(next: number) {
    setRequestedPage(next)
    listTop.current?.scrollIntoView?.({ block: 'start' })
  }

  return (
    <section className="data-quality-page" data-testid="data-quality-page">
      <header className="data-quality-heading">
        <div><span>ПРОВЕРКА 1С</span><h1>Контроль данных</h1><p>Находим ошибки в карточках контрагентов и договорах.</p></div>
        <div className="data-quality-actions">
          <label>База 1С<Select ariaLabel="База 1С" value={String(selectedIntegrationId)} options={integrations.map((integration) => ({ value: String(integration.id), label: integration.name }))} onValueChange={(value) => onSelect(Number(value))} /></label>
          <button className="cabinet-button" type="button" onClick={onRefresh}><RefreshCw size={16} />Обновить</button>
        </div>
      </header>
      <div className="data-quality-summary">
        <SummaryCard icon={<CircleAlert />} label="Критические" value={report.summary.totals.critical} tone="critical" />
        <SummaryCard icon={<AlertTriangle />} label="Предупреждения" value={report.summary.totals.warning} tone="warning" />
        <SummaryCard icon={<ScanSearch />} label="Всего проблем" value={report.summary.totals.issues} />
        <SummaryCard icon={<Database />} label="Проверено объектов" value={report.summary.totals.checkedObjects} />
      </div>
      <div className="data-quality-toolbar">
        <label>Важность<Select ariaLabel="Важность" value={severity} options={severityOptions} onValueChange={(value) => filterBy(setSeverity, value as SeverityFilter)} /></label>
        <label>Категория<Select ariaLabel="Категория" value={category} options={categoryOptions} onValueChange={(value) => filterBy(setCategory, value as CategoryFilter)} /></label>
        <label>Тип контрагента<Select ariaLabel="Тип контрагента" value={legalType} options={legalTypeOptions} onValueChange={(value) => filterBy(setLegalType, value as LegalTypeFilter)} /></label>
        <time dateTime={report.summary.checkedAt}>Проверено {formatDate(report.summary.checkedAt)}</time>
      </div>
      <div ref={listTop}>
        <IssueList issues={page.items} onSelect={setSelectedIssue} />
      </div>
      <DataQualityPager page={page} onPage={goTo} />
      <DataQualityIssueDialog issue={selectedIssue} onClose={() => setSelectedIssue(undefined)} onFix={onFix} />
    </section>
  )
}

function SummaryCard({ icon, label, value, tone = 'neutral' }: { icon: React.ReactNode; label: string; value: number; tone?: string }) {
  return <article className={`data-quality-card data-quality-card-${tone}`}><span>{icon}</span><strong>{value}</strong><p>{label}</p></article>
}

function IssueList({ issues, onSelect }: { issues: readonly DataQualityIssue[]; onSelect: (issue: DataQualityIssue) => void }) {
  if (issues.length === 0) return <div className="data-quality-empty"><ScanSearch size={28} /><h2>Проблем не обнаружено</h2><p>Для выбранных фильтров список пуст.</p></div>

  return (
    <div className="data-quality-issue-grid">
      {issues.map((issue) => <IssueCard issue={issue} onSelect={onSelect} key={issue.id} />)}
    </div>
  )
}

function IssueCard({ issue, onSelect }: { issue: DataQualityIssue; onSelect: (issue: DataQualityIssue) => void }) {
  const resolution = resolutionOf(issue)

  return (
    <div className="data-quality-issue-item">
      <div className="data-quality-issue-body">
        <button type="button" className="data-quality-issue-card" onClick={() => onSelect(issue)}>
          <span className="data-quality-issue-meta">
            <span className={`data-quality-severity data-quality-severity-${issue.severity}`}>{severityLabels[issue.severity]}</span>
            <span className="data-quality-category">{issue.rule === 'similar_name' ? ruleLabels.similar_name : categoryLabels[issue.category]}</span>
          </span>
          <span className="data-quality-issue-content"><strong>{issue.title}</strong><small>{issue.message}</small></span>
          <span className="data-quality-issue-action">{resolution.kind === 'edit' ? 'Исправить' : 'Подробнее'}<ChevronRight size={16} /></span>
        </button>
        {(issue.openUrl || resolution.kind === 'advice') && (
          <div className="data-quality-issue-actions">
            {issue.openUrl && (
              <OneCLink className="data-quality-open-link" href={issue.openUrl} ariaLabel={`Открыть в 1С: ${issue.title}`}>
                <ExternalLink size={15} />Открыть в 1С
              </OneCLink>
            )}
            {resolution.kind === 'advice' && <DataQualityHint advice={resolution.advice} />}
          </div>
        )}
      </div>
    </div>
  )
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value))
}
