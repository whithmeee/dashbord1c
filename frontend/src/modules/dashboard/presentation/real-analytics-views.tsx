import { useState, type ReactNode } from 'react'
import { Building2, FileCheck2, TrendingUp, Users } from 'lucide-react'
import type { ReportPoint } from '../domain/dashboard-report'
import type { MonthlyAmount, RankedAmount, SalesReport } from '../domain/financial-sales'
import { AnalyticsChart, type AnalyticsChartVariant } from './charts/analytics-chart'
import { ReportDetails } from './reports/report-details'
import { AnalyticsDetailsDialog, type AnalyticsDetailKind } from './analytics-details-dialog'
import { SalesComparisonPanel } from './sales-comparison-panel'
import { OrderAnalyticsPanel } from './order-analytics-panel'
import './analytics-charts.css'

const previewLimit = 5
const numberFormat = new Intl.NumberFormat('ru-RU', { maximumSignificantDigits: 21 })
const monthFormat = new Intl.DateTimeFormat('ru-RU', { month: 'short', timeZone: 'UTC' })

export function AnalyticsOverview({ report }: { report: SalesReport }) {
  const [detail, setDetail] = useState<AnalyticsDetailKind | null>(null)
  const currency = report.money.currency ?? ''

  return (
    <div className="dashboard-reports analytics-overview">
      <Metric icon={<TrendingUp size={20} />} label="Сумма реализаций" value={`${formatAmount(report.totalAmount)} ${currency}`} note="Сумма документов в выбранной валюте" ariaLabel="Подробнее о сумме реализаций" onClick={() => setDetail('total')} />
      <Metric icon={<FileCheck2 size={20} />} label="Проведено реализаций" value={String(report.metrics.salesDocuments)} note="Без помеченных на удаление" ariaLabel="Подробнее о проведённых реализациях" onClick={() => setDetail('documents')} />
      <Metric icon={<Users size={20} />} label="Покупатели" value={String(report.metrics.customers)} note="По проведённым реализациям" ariaLabel="Подробнее о покупателях" onClick={() => setDetail('customers')} />
      <Metric icon={<Building2 size={20} />} label="Организации" value={String(report.metrics.organizations)} note="В выбранной валюте" ariaLabel="Подробнее об организациях" onClick={() => setDetail('organizations')} />
      <div className="analytics-overview-charts">
        <ReportCard title="Реализации по месяцам" description="Сумма документов" currency={currency} points={points(report.monthly)} color="var(--analytics-sales, #2676d8)" variant="area" />
        <ReportCard title="Покупатели по реализациям" chartLabel="Суммы реализаций по покупателям" description="Сумма документов" currency={currency} points={rankedPoints(report.customers)} color="var(--analytics-ranked, #3478be)" variant="ranked" />
      </div>
      <SalesComparisonPanel report={report} />
      <OrderAnalyticsPanel report={report} />
      <AnalyticsDetailsDialog kind={detail} report={report} onClose={() => setDetail(null)} />
    </div>
  )
}

export function AnalyticsCatalog({ report }: { report: SalesReport }) {
  const currency = report.money.currency ?? ''
  const reports = realReports(report)

  return (
    <div className="dashboard-reports financial-report-catalog" data-testid="real-report-catalog">
      {reports.map(({ key, ...item }) => (
        <ReportCard key={key} {...item} currency={item.count ? '' : currency} />
      ))}
    </div>
  )
}

function Metric({ icon, label, value, note, ariaLabel, onClick }: { icon: ReactNode; label: string; value: string; note: string; ariaLabel: string; onClick(): void }) {
  return <button type="button" className="dashboard-metric dashboard-metric-button" aria-label={ariaLabel} onClick={onClick}><span className="dashboard-metric-icon">{icon}</span><span>{label}</span><strong>{value}</strong><small>{note}</small></button>
}

function ReportCard({ title, description, points, color, variant, currency, chartLabel = title, count = false }: {
  title: string
  description: string
  points: ReportPoint[]
  color: string
  variant: AnalyticsChartVariant
  currency: string
  chartLabel?: string
  count?: boolean
}) {
  const chartPoints = variant === 'ranked' ? points.slice(0, previewLimit) : points
  const subtitle = chartPoints.length < points.length ? `Топ-${chartPoints.length} из ${points.length}` : description
  const label = count ? 'Количество' : 'Сумма'
  const format = (amount: number) => withUnit(numberFormat.format(amount), currency, ' ')

  return (
    <article className="dashboard-report analytics-chart-card">
      <header>
        <h2>{title}</h2>
        <p>{withUnit(subtitle, currency, ' · ')}</p>
      </header>
      <AnalyticsChart points={chartPoints} title={chartLabel} variant={variant} series={{ label, color, format, whole: count }} />
      <ReportDetails buttonLabel="Данные" points={points} label={title} values={{ heading: withUnit(label, currency, ', '), format }} />
    </article>
  )
}

function realReports(report: SalesReport) {
  return [
    { key: 'sales', title: 'Реализации по месяцам', description: 'Сумма документов', points: points(report.monthly), color: 'var(--analytics-sales, #2676d8)', variant: 'area' as const },
    { key: 'customers', title: 'Топ покупателей', description: 'По сумме реализаций', points: rankedPoints(report.customers), color: 'var(--analytics-ranked, #3478be)', variant: 'ranked' as const },
    { key: 'organizations', title: 'Реализации по организациям', description: 'По сумме документов', points: rankedPoints(report.organizations), color: 'var(--analytics-organizations, #6861ce)', variant: 'ranked' as const },
    { key: 'receipts', title: 'Поступления на расчётный счёт', description: 'Движение денег, не выручка', points: points(report.receipts), color: 'var(--analytics-receipts, #25866c)', variant: 'bar' as const },
    { key: 'payments', title: 'Списания с расчётного счёта', description: 'Движение денег, не расходы', points: points(report.payments), color: 'var(--analytics-payments, #b76588)', variant: 'bar' as const },
    { key: 'documents', title: 'Количество реализаций', description: 'Проведённые документы по месяцам', points: report.monthly.map((item) => ({ label: monthLabel(item.period), amount: item.documentCount })), color: 'var(--analytics-documents, #d68b20)', variant: 'bar' as const, count: true },
  ]
}

function points(items: readonly MonthlyAmount[]) { return items.map((item) => ({ label: monthLabel(item.period), amount: item.amount })) }
function rankedPoints(items: readonly RankedAmount[]) { return items.map((item) => ({ label: item.name, amount: item.amount })) }
function monthLabel(period: string) { return monthFormat.format(new Date(`${period}-01T00:00:00Z`)).replace('.', '') }
function formatAmount(amount: number) { return amount.toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }

function withUnit(text: string, unit: string, separator: string): string {
  return unit ? `${text}${separator}${unit}` : text
}
