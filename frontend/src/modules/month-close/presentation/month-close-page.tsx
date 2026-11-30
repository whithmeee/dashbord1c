import { useEffect, useMemo, useRef, useState, useSyncExternalStore, type ReactNode } from 'react'
import { AlertCircle, CalendarClock, Database, LoaderCircle, RotateCcw } from 'lucide-react'
import { describeError } from '../../../shared/api'
import { integrationOptionsStore } from '../../integrations/integrations-runtime'
import { monthCloseStore } from '../month-close-runtime'
import { MonthCloseWorkspace } from './month-close-workspace'
import { useScanProgress } from './use-scan-progress'
import './month-close.css'
import './month-close-responsive.css'

export function MonthClosePage({ target }: { target?: { integrationId: number; month: string; check: string } } = {}) {
  const integrations = useSyncExternalStore(integrationOptionsStore.subscribe, integrationOptionsStore.getSnapshot, integrationOptionsStore.getSnapshot)
  const closing = useSyncExternalStore(monthCloseStore.subscribe, monthCloseStore.getSnapshot, monthCloseStore.getSnapshot)
  const [integrationId, setIntegrationId] = useState<number>()
  const [month, setMonth] = useState(() => target?.month ?? monthNow())
  const openedTarget = useRef(false)
  const active = useMemo(() => integrations.status === 'success' ? integrations.items.filter((item) => item.isActive) : [], [integrations])
  const scanning = closing.status === 'loading'
  const progress = useScanProgress(scanning)

  useEffect(() => { void integrationOptionsStore.load() }, [])
  useEffect(() => {
    if (integrationId === undefined && active[0]) {
      setIntegrationId(active.find(({ id }) => id === target?.integrationId)?.id ?? active[0].id)
    }
  }, [active, integrationId, target])
  useEffect(() => {
    if (integrationId === undefined) return
    let current = true
    void monthCloseStore.load(integrationId, month).then(() => {
      if (!current || !target || openedTarget.current || integrationId !== target.integrationId || month !== target.month) return
      const state = monthCloseStore.getSnapshot()
      if (state.status === 'success' && state.summary.checks.some(({ key }) => key === target.check)) {
        openedTarget.current = true
        void monthCloseStore.openCheck(target.check)
      }
    })
    return () => { current = false }
  }, [integrationId, month, target])

  if (integrations.status === 'error') return <PageState icon={<AlertCircle />} title="Не удалось загрузить базы 1С" text={describeError(integrations.error)} retry={() => void integrationOptionsStore.retry()} />
  if (integrations.status !== 'success') return <PageState icon={<LoaderCircle className="month-close-spinner" />} title="Загружаем базы 1С" text="Получаем доступные подключения." />
  if (active.length === 0) return <PageState icon={<Database />} title="Нет активных баз 1С" text="Подключите базу, чтобы проверить готовность месяца." />
  if (closing.status === 'error') return <PageState icon={<AlertCircle />} title="Проверка не выполнена" text={describeError(closing.error)} retry={() => void monthCloseStore.load(closing.integrationId, closing.month)} />

  const summary = closing.status === 'success' ? closing.summary : closing.status === 'loading' ? closing.previous : undefined
  if (!summary || integrationId === undefined) return <PageState icon={<CalendarClock />} title="Проверяем месяц" text={`Сканируем документы из 1С · ${progress}%`} progress={progress} />

  return (
    <MonthCloseWorkspace
      summary={summary}
      integrations={active}
      integrationId={integrationId}
      month={month}
      scanning={scanning}
      progress={progress}
      details={closing.status === 'success' ? closing.details : { status: 'idle' }}
      onIntegrationChange={setIntegrationId}
      onMonthChange={setMonth}
      onScan={() => void monthCloseStore.scan()}
      onOpenCheck={(check) => void monthCloseStore.openCheck(check)}
      onCloseDetails={monthCloseStore.closeDetails}
    />
  )
}

function PageState({ icon, title, text, progress, retry }: { icon: ReactNode; title: string; text: string; progress?: number; retry?: () => void }) {
  return (
    <section className="month-close-state" data-testid="month-close-state">
      {icon}<h2>{title}</h2><p>{text}</p>
      {progress !== undefined && <div className="month-close-progress"><span style={{ width: `${progress}%` }} /></div>}
      {retry && <button className="cabinet-button cabinet-button-primary" type="button" onClick={retry}><RotateCcw size={16} />Повторить</button>}
    </section>
  )
}

function monthNow(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
}
