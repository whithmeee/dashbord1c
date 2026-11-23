import { describe, expect, it } from 'vitest'
import { mapDocumentDraft } from './document-draft-mapper'
import { kindOf } from './document-kinds'
import { draftResponse } from '../testing/document-draft-fixture'

const saleKind = {
  key: 'sale',
  label: 'Реализация (УПД, накладная)',
  short_label: 'Реализация',
  direction: 'sale',
  items_part: 'Товары',
  counterparty_label: 'Покупатель',
  organization_label: 'Организация-продавец',
  uses_units: true,
  uses_warehouse: true,
  has_items: true,
}

describe('document kinds', () => {
  it('reads the kinds offered by the server and finds the kind of the document', () => {
    const draft = mapDocumentDraft({ ...draftResponse, kinds: [saleKind], data: { ...draftResponse.data, type: 'sale' } })

    expect(draft.data.type).toBe('sale')
    expect(kindOf(draft.data)).toMatchObject({ key: 'sale', shortLabel: 'Реализация', counterpartyLabel: 'Покупатель', organizationLabel: 'Организация-продавец', hasItems: true })
  })

  it('keeps the documents of the first two kinds readable when the server sends no kinds', () => {
    const receipt = mapDocumentDraft(draftResponse).data
    const invoice = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, type: 'invoice' } }).data

    expect(kindOf(receipt)).toMatchObject({ shortLabel: 'УПД', counterpartyLabel: 'Поставщик', hasItems: true })
    expect(kindOf(invoice)).toMatchObject({ shortLabel: 'Счёт', hasItems: false })
  })

  it('accepts the mode without units used by documents of services', () => {
    const data = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, unit_mode: 'none' } }).data

    expect(data.unitMode).toBe('none')
  })
})
