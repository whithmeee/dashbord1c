import { expect, it } from 'vitest'
import { readWorkLink } from './work-link'

it('restores the automation destination with its integration and target', () => {
  expect(readWorkLink('?section=documents&integration_id=7&document_id=21'))
    .toEqual({ section: 'documents', integrationId: 7, documentId: 21 })
  expect(readWorkLink('?section=month-close&integration_id=7&month=2026-11&check=unposted'))
    .toEqual({ section: 'month-close', integrationId: 7, month: '2026-11', check: 'unposted' })
})

it('rejects malformed periods and unrelated sections', () => {
  expect(readWorkLink('?section=month-close&integration_id=7&month=2026-13&check=unposted')).toBeUndefined()
  expect(readWorkLink('?section=security&integration_id=7&document_id=21')).toBeUndefined()
})
