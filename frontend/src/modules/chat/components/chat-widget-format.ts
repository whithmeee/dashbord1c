import type { ChatWidgetColumnType } from '../domain/chat'

const numericTypes = new Set<ChatWidgetColumnType>(['number', 'integer', 'money', 'percent'])
const numberFormat = new Intl.NumberFormat('ru-RU', { maximumSignificantDigits: 21 })
const integerFormat = new Intl.NumberFormat('ru-RU')
const identifier = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i

export function describeWidgetTitle(rawTitle: string): { title: string; period?: string } {
  const [entity, period] = rawTitle.split(/, (?=\d{2}\.\d{2}\.\d{4} – \d{2}\.\d{2}\.\d{4}$)/u)
  const technical = /^(Document|Catalog|AccumulationRegister|InformationRegister|AccountingRegister)_(.+)$/u.exec(entity)
  if (!technical) return { title: entity, period }

  const [, type, name] = technical
  const title = type.endsWith('Register') ? name.replace(/_RecordType$/u, '') : name

  return { title, period }
}

export function formatWidgetColumnLabel(label: string): string {
  return label.replace(/^([^:]+):\s*\1$/iu, '$1')
}

export function isOneCIdentifier(value: unknown): value is string {
  return typeof value === 'string' && identifier.test(value)
}

export function isNumericColumn(type: ChatWidgetColumnType): boolean {
  return numericTypes.has(type)
}

export function formatWidgetCell(value: unknown, type: ChatWidgetColumnType): string {
  if (value === null || value === undefined) {
    return '—'
  }

  if (typeof value === 'object') {
    return JSON.stringify(value)
  }

  if (isNumericColumn(type)) {
    if (typeof value === 'number' && Number.isFinite(value)) {
      return numberFormat.format(value)
    }

    if (typeof value === 'string') {
      const decimal = /^([+-]?)(\d+)(\.\d+)?$/.exec(value)
      if (decimal) {
        const [, sign, whole, fraction = ''] = decimal
        return sign + integerFormat.format(BigInt(whole)) + fraction.replace('.', ',')
      }
    }
  }

  return String(value)
}
