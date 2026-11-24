import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentEditor } from './document-editor'
import { DocumentPreview } from './document-preview'

const kinds = [
  { key: 'factura_in', label: 'Счёт-фактура полученный', short_label: 'Счёт-фактура', direction: 'purchase', items_part: null, counterparty_label: 'Поставщик', organization_label: 'Организация-покупатель', uses_units: false, uses_warehouse: false, has_items: false, correction: false, vat_total: true },
  { key: 'correction_receipt', label: 'Корректировка поступления, товары (УКД)', short_label: 'УКД', direction: 'purchase', items_part: 'Товары', counterparty_label: 'Поставщик', organization_label: 'Организация-покупатель', uses_units: false, uses_warehouse: false, has_items: true, correction: true, vat_total: false },
]

const baseDocument = { number: '418', date: '2026-11-10', ref_key: null, match: 'missing', chosen_key: null }

function draft(type: string, data: Record<string, unknown> = {}) {
  return mapDocumentDraft({ ...draftResponse, kinds, data: { ...draftResponse.data, type, warehouse_mode: 'none', base_document: baseDocument, vat_total: 200, ...data } }).data
}

function editor(type: string, data: Record<string, unknown> = {}) {
  return renderToStaticMarkup(<DocumentEditor data={draft(type, data)} disabled={false} onSave={() => undefined} />)
}

describe('document editor for correction documents', () => {
  it('asks for the original document and the values before the correction', () => {
    const html = editor('correction_receipt')

    expect(html).toContain('Исходный документ')
    expect(html).toContain('Номер исходного документа')
    expect(html).toContain('Не найден в 1С')
    expect(html).toContain('Было: количество, позиция 1')
    expect(html).toContain('Было: сумма, позиция 1')
  })

  it('offers the originals of the base when several fit', () => {
    const candidates = [{ key: 'receipt-1', name: '№ 418 от 10.11.2026', details: '1 000,00 ₽' }, { key: 'receipt-2', name: '№ 418 от 10.11.2026', details: '2 000,00 ₽' }]

    expect(editor('correction_receipt', { base_document: { ...baseDocument, match: 'ambiguous', candidates } })).toContain('Выбрать исходный документ')
  })

  it('does not ask for an original or for values before in an ordinary document', () => {
    const html = editor('receipt')

    expect(html).not.toContain('Исходный документ')
    expect(html).not.toContain('Было: количество')
  })
})

describe('document editor for invoices', () => {
  it('shows the amount of VAT of an invoice and no items', () => {
    const html = editor('factura_in')

    expect(html).toContain('Сумма НДС')
    expect(html).not.toContain('Позиции')
  })

  it('does not show the amount of VAT of other documents', () => {
    expect(editor('correction_receipt')).not.toContain('Сумма НДС')
  })
})

describe('document preview of the new kinds', () => {
  it('shows the original document of a correction with its state in the base', () => {
    const html = renderToStaticMarkup(<DocumentPreview data={draft('correction_receipt')} />)

    expect(html).toContain('Исходный документ: № 418 от 10.11.2026')
    expect(html).toContain('Нет в 1С')
  })

  it('shows the VAT of an invoice', () => {
    expect(renderToStaticMarkup(<DocumentPreview data={draft('factura_in')} />)).toContain('В том числе НДС')
  })
})
