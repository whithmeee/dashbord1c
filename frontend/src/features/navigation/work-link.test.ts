import { expect, it } from 'vitest'
import { readWorkLink } from './work-link'

it('restores the automation destination with its integration and target', () => {
  expect(readWorkLink('?section=documents&integration_id=7&document_id=21'))
    .toEqual({ section: 'documents', integrationId: 7, documentId: 21 })
  expect(readWorkLink('?section=month-close&integration_id=7&month=2026-11&check=unposted'))
    .toEqual({ section: 'month-close', integrationId: 7, month: '2026-11', check: 'unposted' })
})

it('opens a chat source in the same report period and currency', () => {
  expect(readWorkLink('?section=receivables&integration_id=7&month=2026-10'))
    .toEqual({ section: 'receivables', integrationId: 7, month: '2026-10' })
  expect(readWorkLink('?section=dashboards&integration_id=7&from=2026-11-01&to=2026-11-30&currency_key=rub'))
    .toEqual({ section: 'dashboards', integrationId: 7, period: { from: '2026-11-01', to: '2026-11-30' }, currencyKey: 'rub' })
})

it('rejects malformed periods and unrelated sections', () => {
  expect(readWorkLink('?section=month-close&integration_id=7&month=2026-13&check=unposted')).toBeUndefined()
  expect(readWorkLink('?section=security&integration_id=7&document_id=21')).toBeUndefined()
})
