import { useEffect, useRef, useState, useSyncExternalStore, type ReactNode } from 'react'
import { motion, useReducedMotion } from 'motion/react'
import { RefreshCw } from 'lucide-react'
import type { WorkLink } from '../../../features/navigation/work-link'
import { describeError } from '../../../shared/api'
import { Select } from '../../../shared/ui/select'
import { authSessionStore } from '../../auth/react/auth-runtime'
import { integrationOptionsStore } from '../../integrations/integrations-runtime'
import { financialSalesStore } from '../financial-sales-runtime'
import type { SalesMonths } from '../domain/financial-sales'
import { AnalyticsCatalog, AnalyticsOverview } from './real-analytics-views'
import './page/dashboard.css'
import './page/dashboard-overview.css'
import './reports/dashboard-reports.css'
import './financial-sales-page.css'

export type AnalyticsView = 'overview' | 'catalog'

export function FinancialSalesPage({
  view,
  navigation,
  target,
}: {
  view: AnalyticsView
  navigation: ReactNode
  target?: Extract<WorkLink, { section: 'dashboards' }>
}) {
  const integrations = useSyncExternalStore(integrationOptionsStore.subscribe, integrationOptionsStore.getSnapshot, integrationOptionsStore.getSnapshot)
  const sales = useSyncExternalStore(financialSalesStore.subscribe, financialSalesStore.getSnapshot, financialSalesStore.getSnapshot)
  const session = useSyncExternalStore(authSessionStore.subscribe, authSessionStore.getSnapshot, authSessionStore.getSnapshot)
  const reducedMotion = useReducedMotion()
  const [selectedIntegrationId, setSelectedIntegrationId] = useState<number | undefined>(target?.integrationId)
  const [months, setMonths] = useState<SalesMonths>(6)
  const [linkedPeriod, setLinkedPeriod] = useState(target?.period)
  const linkedCurrency = useRef(target?.currencyKey)

  useEffect(() => { void integrationOptionsStore.load() }, [])
  useEffect(() => {
    if (session.status !== 'authenticated-client') financialSalesStore.reset()
  }, [session])
  useEffect(() => {
    if (integrations.status !== 'success') return
    const activeItems = integrations.items.filter((item) => item.isActive && item.status === 'active')
    const selected = activeItems.find((item) => item.id === selectedIntegrationId) ?? activeItems[0]
    if (!selected) return
    if (selected.id !== selectedIntegrationId) setSelectedIntegrationId(selected.id)
    financialSalesStore.setIntegration(selected.id)
    if (linkedCurrency.current && selected.id === target?.integrationId) {
      financialSalesStore.setCurrency(linkedCurrency.current)
      linkedCurrency.current = undefined
    }
    financialSalesStore.setMonths(months)
    financialSalesStore.setPeriod(linkedPeriod)
    void financialSalesStore.load()
  }, [integrations, selectedIntegrationId, months, linkedPeriod, target?.integrationId])

  const activeIntegrations = integrations.status === 'success'
    ? integrations.items.filter((item) => item.isActive && item.status === 'active')
    : []
  const report = sales.status === 'success' ? sales.report : undefined

  return (
    <section className="dashboard financial-sales-page" data-testid="financial-dashboard">
      <div className="dashboard-overview-topbar">
        {navigation}
        <button className="dashboard-refresh" onClick={() => void financialSalesStore.retry()} disabled={sales.status === 'loading'} type="button">
          <RefreshCw size={16} /> Обновить
        </button>
      </div>
      <header className="dashboard-header financial-sales-header">
        <div>
          <span className="application-eyebrow">Данные подключённой 1С</span>
          <h1>{view === 'overview' ? 'Аналитика' : 'Все отчёты'}</h1>
          <p>{report?.period ? `Период: ${formatDate(report.period.from)} — ${formatDate(report.period.to)}` : 'Загружаем доступный период'}</p>
        </div>
      </header>

      <div className="financial-sales-toolbar">
        <label>
          <span>База 1С</span>
          <Select
            ariaLabel="База 1С"
            value={selectedIntegrationId ? String(selectedIntegrationId) : ''}
            onValueChange={(value) => {
              const id = Number(value)
              setSelectedIntegrationId(id)
              financialSalesStore.setIntegration(id)
              void financialSalesStore.load()
            }}
            disabled={activeIntegrations.length === 0}
            testId="financial-integration-select"
            placeholder="Выберите подключение"
            options={activeIntegrations.map((item) => ({ value: String(item.id), label: item.name }))}
          />
        </label>
        {report && report.currencies.length > 0 && (
          <label>
            <span>Валюта документов</span>
            <Select
              ariaLabel="Валюта документов"
              value={report.money.currencyKey ?? ''}
              onValueChange={(value) => {
                financialSalesStore.setCurrency(value)
                void financialSalesStore.load()
              }}
              testId="financial-currency-select"
              options={report.currencies.map((currency) => ({
                value: currency.key,
                label: `${currency.name} · ${currency.documentCount} док.`,
              }))}
            />
          </label>
        )}
        <div className="dashboard-periods" role="group" aria-label="Период отчёта">
          {([{ value: 1, label: '1 месяц' }, { value: 3, label: '3 месяца' }, { value: 6, label: '6 месяцев' }, { value: 12, label: '1 год' }] as const).map(({ value, label }) => (
            <button
              key={value}
              type="button"
              aria-pressed={!linkedPeriod && months === value}
              onClick={() => {
                setMonths(value)
                setLinkedPeriod(undefined)
                financialSalesStore.setPeriod(undefined)
                financialSalesStore.setMonths(value)
                void financialSalesStore.load()
              }}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {integrations.status === 'loading' && <p role="status">Загружаем подключения…</p>}
      {integrations.status === 'error' && <StateCard title="Не удалось загрузить подключения" action={() => void integrationOptionsStore.retry()} />}
      {integrations.status === 'success' && activeIntegrations.length === 0 && <StateCard title="Нет активных подключений 1С" />}
      {sales.status === 'loading' && <p role="status">Загружаем аналитику из 1С…</p>}
      {sales.status === 'error' && <StateCard title="Аналитика 1С недоступна" message={describeError(sales.error)} action={() => void financialSalesStore.retry()} />}
      {sales.status === 'success' && sales.report.financialStatus === 'empty' && <StateCard title="В 1С нет проведённых реализаций с указанной валютой" />}
      {sales.status === 'success' && sales.report.financialStatus === 'available' && (
        <motion.div
          key={view}
          initial={reducedMotion ? false : { opacity: 0, y: 6 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: reducedMotion ? 0 : 0.18 }}
        >
          {view === 'overview'
            ? <AnalyticsOverview report={sales.report} />
            : <AnalyticsCatalog report={sales.report} />}
        </motion.div>
      )}
    </section>
  )
}

function StateCard({ title, message, action }: { title: string; message?: string; action?: () => void }) {
  return <div className="dashboard-state" role={message ? 'alert' : undefined}><h2>{title}</h2>{message && <p>{message}</p>}{action && <button className="dashboard-refresh" type="button" onClick={action}>Повторить</button>}</div>
}

function formatDate(value: string) { return new Intl.DateTimeFormat('ru-RU').format(new Date(`${value}T00:00:00Z`)) }

export { AnalyticsCatalog, AnalyticsOverview } from './real-analytics-views'
