import { record } from './admin'
import type { CheckLevel, ConnectionCheck, ConnectionReport } from './connection-report'

const statuses = ['ok', 'warning', 'error'] as const
const levels = ['ok', 'info', 'warning', 'error'] as const

export function mapConnectionReport(value: unknown): ConnectionReport {
  const dto = record(value)
  const status = statuses.find((candidate) => candidate === dto.status)
  if (status === undefined || !Array.isArray(dto.checks)) throw new Error('Некорректный отчёт о подключении')
  const configuration = record(dto.configuration ?? {}).label
  return {
    status,
    configuration: typeof configuration === 'string' ? configuration : null,
    checks: dto.checks.map(mapCheck),
  }
}

function mapCheck(value: unknown): ConnectionCheck {
  const dto = record(value)
  const level = levels.find((candidate): candidate is CheckLevel => candidate === dto.level)
  if (level === undefined || typeof dto.title !== 'string' || typeof dto.message !== 'string') {
    throw new Error('Некорректный отчёт о подключении')
  }
  return { level, title: dto.title, message: dto.message }
}
