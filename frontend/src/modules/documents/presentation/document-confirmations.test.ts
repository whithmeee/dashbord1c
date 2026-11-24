import { describe, expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'
import { confirmationFor } from './document-confirmations'

const draft = mapDocumentDraft(draftResponse)

describe('document confirmations', () => {
  it('tells what will be created in 1C before the write and lists the main data', () => {
    const confirmation = confirmationFor('write', draft)

    expect(confirmation.title).toBe('Записать документ в 1С?')
    expect(confirmation.description).toContain('непроведённым')
    expect(confirmation.tone).toBe('primary')
    expect(confirmation.details).toEqual([
      { label: 'Вид', value: 'Поступление (УПД, накладная)' },
      { label: 'Документ', value: '№ 418 от 10.11.2026' },
      { label: 'Поставщик', value: 'Ромашка' },
      { label: 'Организация-покупатель', value: 'Осминог' },
      { label: 'Сумма', value: '1 000 ₽' },
      { label: 'Предупреждения', value: '1, проверьте их' },
    ])
  })

  it('names the original document of a correction', () => {
    const baseDocument = { number: '77', date: '2026-11-01', ref_key: 'receipt-1', match: 'found', chosen_key: null }
    const kind = { key: 'correction_receipt', label: 'УКД', short_label: 'УКД', direction: 'purchase', items_part: 'Товары', counterparty_label: 'Поставщик', organization_label: 'Организация-покупатель', uses_units: false, uses_warehouse: false, has_items: true, correction: true, vat_total: false }
    const correction = mapDocumentDraft({ ...draftResponse, kinds: [kind], data: { ...draftResponse.data, type: 'correction_receipt', base_document: baseDocument } })

    expect(confirmationFor('write', correction).details).toContainEqual({ label: 'Исходный документ', value: '№ 77 от 01.11.2026' })
  })

  it('warns that re-recognition drops the edits and asks in a dangerous tone', () => {
    const confirmation = confirmationFor('retry', draft)

    expect(confirmation).toMatchObject({ title: 'Распознать документ заново?', confirmLabel: 'Распознать снова', tone: 'danger' })
    expect(confirmation.description).toContain('правки')
  })

  it('says a draft is removed without touching 1C and a written document stays in 1C', () => {
    const written = mapDocumentDraft({ ...draftResponse, status: 'written', onec_number: '000123' })

    expect(confirmationFor('remove', draft).description).toContain('В 1С ничего не записывалось')
    expect(confirmationFor('remove', written).description).toContain('останется')
    expect(confirmationFor('remove', draft).tone).toBe('danger')
  })
})
