import { useEffect, useState } from 'react'
import { ApiError, describeError } from '../../../../shared/api'
import { Select } from '../../../../shared/ui/select'
import { authSessionStore } from '../../../auth/react/auth-runtime'
import { getRichStoneOrganizations, getRichStoneSnapshot } from '../../adapters/http/http-rich-stone'
import { RichStoneCards } from './rich-stone-cards'
import './rich-stone.css'

type LoadResult<T> = { value: T } | { error: unknown }

function useReportRequest<T>(load: (signal: AbortSignal) => Promise<T>) {
  const [result, setResult] = useState<LoadResult<T>>()
  useEffect(() => {
    const controller = new AbortController()
    queueMicrotask(() => {
      if (controller.signal.aborted) return
      void load(controller.signal).then(
        (value) => { if (!controller.signal.aborted) setResult({ value }) },
        (error: unknown) => {
          if (controller.signal.aborted) return
          if (error instanceof ApiError && error.status === 401) authSessionStore.expireSession()
          setResult({ error })
        },
      )
    })
    return () => controller.abort()
  }, [load])
  return result
}

const months = new Intl.DateTimeFormat('ru-RU', { month: 'long', year: 'numeric', timeZone: 'UTC' })

function monthOptions() {
  const today = new Date()
  return Array.from({ length: 36 }, (_, offset) => {
    const date = new Date(Date.UTC(today.getFullYear(), today.getMonth() - offset, 1))
    return { value: date.toISOString().slice(0, 7), label: months.format(date) }
  })
}

export function RichStoneDashboard({ integrationId }: { integrationId: number }) {
  const [attempt, setAttempt] = useState(0)
  return <OrganizationReport key={attempt} integrationId={integrationId} retry={() => setAttempt((value) => value + 1)} />
}

function OrganizationReport({ integrationId, retry }: { integrationId: number; retry: () => void }) {
  const [load] = useState(() => (signal: AbortSignal) => getRichStoneOrganizations(integrationId, signal))
  const result = useReportRequest(load)

  if (!result) return <p role="status">Загружаем организации…</p>
  if ('error' in result) return <ReportError error={result.error} retry={retry} />

  const organizations = Object.entries(result.value.organizations)
  if (organizations.length === 0) return <p role="status">Для этого подключения ещё не настроено сопоставление организаций.</p>
  return <OrganizationFilters integrationId={integrationId} organizations={organizations} />
}

function OrganizationFilters({ integrationId, organizations }: { integrationId: number; organizations: [string, string][] }) {
  const [options] = useState(monthOptions)
  const [month, setMonth] = useState(options[1].value)
  const [organization, setOrganization] = useState('')
  const [revision, setRevision] = useState(0)
  const refresh = () => setRevision((value) => value + 1)
  const selectedName = organizations.find(([id]) => id === organization)?.[1]

  return (
    <div className="rich-stone-dashboard" data-testid="rich-stone-dashboard">
      <div className="rich-stone-filters financial-sales-toolbar">
        <label>
          <span>Организация 1С</span>
          <Select ariaLabel="Организация 1С" value={organization} onValueChange={(value) => {
            setOrganization(value)
            setRevision(0)
          }} options={organizations.map(([value, label]) => ({ value, label }))} placeholder="Выберите организацию" />
        </label>
        <label>
          <span>Месяц отчёта</span>
          <Select ariaLabel="Месяц отчёта" value={month} onValueChange={(value) => {
            setMonth(value)
            setRevision(0)
          }} options={options} />
        </label>
      </div>
      {selectedName
        ? <SnapshotResult key={`${organization}:${month}:${revision}`} integrationId={integrationId} organization={organization}
            month={month} force={revision > 0} refresh={refresh} name={selectedName} />
        : <p role="status" className="dashboard-state">Выберите организацию, чтобы открыть управленческий обзор.</p>}
    </div>
  )
}

function SnapshotResult({ integrationId, organization, month, force, refresh, name }: {
  integrationId: number
  organization: string
  month: string
  force: boolean
  refresh: () => void
  name: string
}) {
  const [load] = useState(() => (signal: AbortSignal) => getRichStoneSnapshot(integrationId, organization, month, force, signal))
  const result = useReportRequest(load)

  if (!result) return <p role="status">Читаем отчёт из 1С…</p>
  if ('error' in result) return <ReportError error={result.error} retry={refresh} />

  return (
    <>
      <div className="rich-stone-snapshot-header">
        <p>Снимок от {new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(result.value.fetchedAt))}</p>
        <button type="button" className="dashboard-refresh" onClick={refresh}>Обновить отчёт</button>
      </div>
      <RichStoneCards snapshot={result.value} organizationName={name} />
    </>
  )
}

function ReportError({ error, retry }: { error: unknown; retry: () => void }) {
  return (
    <div className="dashboard-state" role="alert">
      <p>{describeError(error)}</p>
      <button type="button" className="dashboard-refresh" onClick={retry}>Повторить</button>
    </div>
  )
}
