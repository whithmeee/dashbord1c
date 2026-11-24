import { describe, expect, it } from 'vitest'
import { draftResponse } from '../testing/document-draft-fixture'
import { mapDocumentDraft } from './document-draft-mapper'

describe('draft mapper for invoices and corrections', () => {
  it('reads the original document, the VAT amount and the values before the correction', () => {
    const item = { ...draftResponse.data.items[0], before_quantity: 10, before_price: 100, before_amount: 1000 }
    const baseDocument = { number: '418', date: '2026-11-10', ref_key: 'receipt-1', match: 'found', chosen_key: null }
    const { data } = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, base_document: baseDocument, vat_total: 200, items: [item] } })

    expect(data.baseDocument).toEqual({ number: '418', date: '2026-11-10', refKey: 'receipt-1', chosenKey: null, candidates: [], match: 'found' })
    expect(data.vatTotal).toBe(200)
    expect(data.items[0]).toMatchObject({ beforeQuantity: 10, beforePrice: 100, beforeAmount: 1000 })
  })

  it('keeps drafts saved before the new kinds readable', () => {
    const { data } = mapDocumentDraft(draftResponse)

    expect(data.baseDocument).toMatchObject({ number: '', date: '', refKey: null, match: 'missing' })
    expect(data.vatTotal).toBe(0)
    expect(data.items[0]).toMatchObject({ beforeQuantity: 0, beforePrice: 0, beforeAmount: 0 })
  })

  it('reads the flags of the kinds', () => {
    const kind = { key: 'correction_sale', label: 'УКД', short_label: 'УКД', direction: 'sale', items_part: 'Товары', counterparty_label: 'Покупатель', organization_label: 'Организация-продавец', uses_units: false, uses_warehouse: false, has_items: true, correction: true, vat_total: false }

    expect(mapDocumentDraft({ ...draftResponse, kinds: [kind] }).data.kinds[0]).toMatchObject({ correction: true, vatTotal: false })
  })
})
