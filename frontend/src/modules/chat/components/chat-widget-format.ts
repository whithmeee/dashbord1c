import type { ChatWidgetColumnType } from '../domain/chat'

const numericTypes = new Set<ChatWidgetColumnType>(['number', 'integer', 'money', 'percent'])
const numberFormat = new Intl.NumberFormat('ru-RU', { maximumSignificantDigits: 21 })
const integerFormat = new Intl.NumberFormat('ru-RU')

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
