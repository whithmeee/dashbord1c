import type { ChatWidgetColumnType } from '../domain/chat'

const numericTypes = new Set<ChatWidgetColumnType>(['number', 'integer', 'money', 'percent'])
const numberFormat = new Intl.NumberFormat('ru-RU', { maximumSignificantDigits: 21 })
const integerFormat = new Intl.NumberFormat('ru-RU')
const hiddenColumns = /^(?:Ref_Key|Recorder(?:_Key)?|LineNumber|DataVersion|Active|ИндексСтрокиДокумента|ВерсияДанных)$|_Type$/iu
const labels: Readonly<Record<string, string>> = {
  Period: 'Дата движения', Date: 'Дата', Number: 'Номер', Description: 'Название', RecordType: 'Вид движения',
  Posted: 'Проведён', DeletionMark: 'Помечен на удаление', ТипРасчетов: 'Тип расчётов', ДокументОплаты: 'Документ оплаты', ДокументДвижения: 'Документ движения',
}
const timestamp = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}):\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/u
const identifier = /^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i

export function describeWidgetTitle(rawTitle: string): { title: string; period?: string } {
  const [entity, period] = rawTitle.split(/, (?=\d{2}\.\d{2}\.\d{4} – \d{2}\.\d{2}\.\d{4}$)/u)
  const technical = /^(Document|Catalog|AccumulationRegister|InformationRegister|AccountingRegister)_(.+)$/u.exec(entity)
  if (!technical) return { title: entity, period }

  const [, type, name] = technical
  const title = type.endsWith('Register') ? name.replace(/_RecordType$/u, '') : name

  return { title: readableLabel(title), period }
}

export function formatWidgetColumnLabel(label: string, key: string): string {
  const name = label.replace(/^([^:]+):\s*\1$/iu, '$1')
  return labels[key] ?? readableLabel(name)
}

export function isVisibleWidgetColumn(key: string): boolean {
  return !hiddenColumns.test(key)
}

function readableLabel(label: string): string {
  return label.replace(/([а-яё])([А-ЯЁ])/gu, '$1 $2')
}

export function isOneCIdentifier(value: unknown): value is string {
  return typeof value === 'string' && identifier.test(value)
}

export function isNumericColumn(type: ChatWidgetColumnType): boolean {
  return numericTypes.has(type)
}

export function formatWidgetCell(value: unknown, type: ChatWidgetColumnType, key: string): string {
  if (value === null || value === undefined) {
    return '—'
  }

  if (isOneCIdentifier(value)) {
    return value === '00000000-0000-0000-0000-000000000000' ? 'Не указан' : 'Название в 1С недоступно'
  }
  if (typeof value === 'object') {
    if (!Array.isArray(value)) {
      for (const field of ['Description', 'Presentation', 'name', 'label']) {
        const description: unknown = Reflect.get(value, field)
        if (typeof description === 'string' && description.trim() && !isOneCIdentifier(description)) return description
      }
    }
    return 'Подробности в 1С'
  }

  if (typeof value === 'boolean') return value ? 'Да' : 'Нет'
  if (typeof value === 'string' && !isNumericColumn(type)) {
    const date = timestamp.exec(value)
    if (date) {
      const [, year, month, day, time] = date
      return year === '0001' ? '—' : [`${day}.${month}.${year}`, time].filter(Boolean).join(' ')
    }
    if (key === 'RecordType' && value === 'Receipt') return 'Приход'
    if (key === 'RecordType' && value === 'Expense') return 'Расход'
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
