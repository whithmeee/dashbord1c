import { describe, expect, it } from 'vitest'
import { reportRows, type ConnectionReport } from './connection-report'

const checks = [
  { level: 'ok', title: 'Связь с 1С', message: 'Схема получена.' },
  { level: 'warning', title: 'Склады', message: 'Не опубликованы.' },
  { level: 'error', title: 'Контрагенты', message: 'Нет прав.' },
  { level: 'info', title: 'Запись', message: 'Проверится при первой загрузке.' },
] as const

function report(status: ConnectionReport['status']): ConnectionReport {
  return { status, configuration: 'Бухгалтерия предприятия', checks }
}

describe('connection report rows', () => {
  it('starts with the verdict and marks every check by its level', () => {
    expect(reportRows(report('error'))).toEqual([
      'Есть ошибки: загрузка документов в эту базу не заработает, пока их не исправить.',
      '✔ Связь с 1С: Схема получена.',
      '⚠ Склады: Не опубликованы.',
      '✖ Контрагенты: Нет прав.',
      'ℹ Запись: Проверится при первой загрузке.',
    ])
  })

  it('tells a base with warnings from a suitable one', () => {
    expect(reportRows(report('warning'))[0]).toContain('есть замечания')
    expect(reportRows(report('ok'))[0]).toContain('База подходит')
  })
})
