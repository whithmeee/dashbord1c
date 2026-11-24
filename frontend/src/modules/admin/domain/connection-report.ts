export type CheckLevel = 'ok' | 'info' | 'warning' | 'error'

export type ConnectionCheck = {
  readonly level: CheckLevel
  readonly title: string
  readonly message: string
}

export type ConnectionReport = {
  readonly status: 'ok' | 'warning' | 'error'
  readonly configuration: string | null
  readonly checks: readonly ConnectionCheck[]
}

const marks: Record<CheckLevel, string> = {
  ok: '✔',
  info: 'ℹ',
  warning: '⚠',
  error: '✖',
}

const summaries: Record<ConnectionReport['status'], string> = {
  ok: 'База подходит: можно загружать документы.',
  warning: 'База работает, но есть замечания: часть возможностей будет недоступна.',
  error: 'Есть ошибки: загрузка документов в эту базу не заработает, пока их не исправить.',
}

export function reportRows(report: ConnectionReport): readonly string[] {
  return [
    summaries[report.status],
    ...report.checks.map((check) => `${marks[check.level]} ${check.title}: ${check.message}`),
  ]
}
