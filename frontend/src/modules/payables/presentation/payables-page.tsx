import { useCallback, useEffect, useMemo, useState, useSyncExternalStore, type ReactNode } from 'react'
import { AlertCircle, Database, LoaderCircle, ReceiptText, RotateCcw } from 'lucide-react'
import { describeError } from '../../../shared/api'
import { integrationOptionsStore } from '../../integrations/integrations-runtime'
import { useScanProgress } from '../../month-close/presentation/use-scan-progress'
import type { PayablesQuery } from '../domain/payables'
import { payablesStore } from '../payables-runtime'
import { today } from './payables-format'
import { PayablesWorkspace } from './payables-workspace'
import '../../month-close/presentation/month-close.css'
import '../../month-close/presentation/month-close-responsive.css'
import './payables.css'
import './payables-table.css'

export function PayablesPage() {
  const integrations = useSyncExternalStore(integrationOptionsStore.subscribe, integrationOptionsStore.getSnapshot, integrationOptionsStore.getSnapshot)
  const state = useSyncExternalStore(payablesStore.subscribe, payablesStore.getSnapshot, payablesStore.getSnapshot)
  const [filters, setFilters] = useState<Omit<PayablesQuery, 'integrationId'> & { integrationId?: number }>({ date: today(), search: '', sort: 'due', direction: 'desc', page: 1 })
  const active = useMemo(() => integrations.status === 'success' ? integrations.items.filter((item) => item.isActive) : [], [integrations])
  const scanning = state.status === 'loading'
  const progress = useScanProgress(scanning)
  const query = useMemo(() => filters.integrationId === undefined ? undefined : { ...filters, integrationId: filters.integrationId }, [filters])
  const changeQuery = useCallback((changes: Partial<PayablesQuery>) => setFilters((current) => ({ ...current, ...changes })), [])

  useEffect(() => { void integrationOptionsStore.load() }, [])
  useEffect(() => {
    if (filters.integrationId === undefined && active[0]) setFilters((current) => ({ ...current, integrationId: active[0].id }))
  }, [active, filters.integrationId])
  useEffect(() => {
    if (query) void payablesStore.load(query)
  }, [query])

  if (integrations.status === 'error') return <PageState icon={<AlertCircle />} title="Не удалось загрузить базы 1С" text={describeError(integrations.error)} retry={() => void integrationOptionsStore.retry()} />
  if (integrations.status !== 'success') return <PageState icon={<LoaderCircle className="month-close-spinner" />} title="Загружаем базы 1С" text="Получаем доступные подключения." />
  if (active.length === 0) return <PageState icon={<Database />} title="Нет активных баз 1С" text="Подключите базу, чтобы увидеть кредиторскую задолженность." />
  if (state.status === 'error') return <PageState icon={<AlertCircle />} title="Кредиторка не загружена" text={describeError(state.error)} retry={() => void payablesStore.load(state.query)} />

  const report = state.status === 'success' ? state.report : state.status === 'loading' ? state.previous : undefined
  if (!report || !query) return <PageState icon={<ReceiptText />} title="Считаем кредиторку" text={`Читаем остатки взаиморасчётов в 1С · ${progress}%`} progress={progress} />

  return <PayablesWorkspace report={report} query={query} integrations={active} scanning={scanning} progress={progress} onQueryChange={changeQuery} onRefresh={() => void payablesStore.refresh()} />
}

function PageState({ icon, title, text, progress, retry }: { icon: ReactNode; title: string; text: string; progress?: number; retry?: () => void }) {
  return (
    <section className="month-close-state" data-testid="payables-state">
      {icon}<h2>{title}</h2><p>{text}</p>
      {progress !== undefined && <div className="month-close-progress"><span style={{ width: `${progress}%` }} /></div>}
      {retry && <button className="cabinet-button cabinet-button-primary" type="button" onClick={retry}><RotateCcw size={16} />Повторить</button>}
    </section>
  )
}
