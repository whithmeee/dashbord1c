import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentEditor } from './document-editor'

describe('document editor calendar', () => {
  it('renders the document date picker and save button', () => {
    const draft = mapDocumentDraft(draftResponse)
    const html = renderToStaticMarkup(
      <DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />,
    )

    expect(html).toContain('Дата документа')
    expect(html).toContain('10.11.2026')
    expect(html).toContain('Сохранить и проверить')
    expect(html).not.toContain('type="date"')
  })
})

describe('document editor duplicates', () => {
  const duplicates = {
    ...draftResponse.data.counterparty,
    ref_key: null,
    match: 'ambiguous',
    candidates: [
      { key: 'supplier-1', name: 'Ромашка', inn: '7701234567', kpp: '' },
      { key: 'supplier-2', name: 'Ромашка (старая)', inn: '7701234567', kpp: '' },
    ],
  }

  it('offers the records of the base when the supplier is duplicated', () => {
    const draft = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, counterparty: duplicates } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('В 1С найдено несколько записей')
    expect(html).toContain('Выбрать запись из 1С')
  })

  it('does not offer a choice when every party is found once', () => {
    const html = renderToStaticMarkup(<DocumentEditor data={mapDocumentDraft(draftResponse).data} disabled={false} onSave={() => undefined} />)

    expect(html).not.toContain('Выбрать запись из 1С')
  })
})

describe('document editor duplicate records', () => {
  const candidates = [
    { key: 'item-1', name: 'Болт М8', details: 'код 00001' },
    { key: 'item-2', name: 'Болт М8', details: 'код 00002' },
  ]

  it('offers the items of the base when the name is duplicated', () => {
    const items = [{ ...draftResponse.data.items[0], ref_key: null, match: 'ambiguous', candidates }]
    const draft = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, items } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Выбрать запись, позиция 1')
  })

  it('offers the contracts of the pair when several exist', () => {
    const contract = { ref_key: null, match: 'ambiguous', candidates: candidates.map((entry) => ({ ...entry, name: 'Основной' })) }
    const draft = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, contract } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Выбрать договор')
  })

  it('offers explicit confirmation for a single suggested contract', () => {
    const contract = { ref_key: null, match: 'ambiguous', candidates: [{ key: 'other', name: 'Договор поставки', details: 'другая карточка: Поставщик' }] }
    const draft = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, contract } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Выбрать договор')
    expect(html).toContain('контрагент в черновике обновится')
  })

  it('does not offer a choice when the items and the contract are found once', () => {
    const html = renderToStaticMarkup(<DocumentEditor data={mapDocumentDraft(draftResponse).data} disabled={false} onSave={() => undefined} />)

    expect(html).not.toContain('Выбрать договор')
    expect(html).not.toContain('Выбрать запись, позиция')
  })
})

describe('document editor units', () => {
  it('renders a unit select for every item and the unit written in the document when it differs', () => {
    const draft = mapDocumentDraft({
      ...draftResponse,
      data: {
        ...draftResponse.data,
        units: [{ key: 'unit-l', name: 'л' }],
        unit_mode: 'edit',
        items: [{ ...draftResponse.data.items[0], unit: 'шт.', unit_key: 'unit-l', unit_name: 'л', catalog_unit_key: 'unit-l' }],
      },
    })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Единица измерения, позиция 1')
    expect(html).toContain('В УПД: шт.')
  })
})

describe('document editor units in a base that does not allow choosing', () => {
  it('shows the unit of the card as text without a select', () => {
    const draft = mapDocumentDraft({
      ...draftResponse,
      data: {
        ...draftResponse.data,
        unit_mode: 'view',
        items: [{ ...draftResponse.data.items[0], unit: 'шт.', unit_key: 'unit-l', unit_name: 'л', catalog_unit_key: 'unit-l' }],
      },
    })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('<output')
    expect(html).toContain('>л</output>')
    expect(html).toContain('В УПД: шт.')
    expect(html).not.toContain('role="combobox" aria-label="Единица измерения')
  })
})

describe('document editor warehouses', () => {
  it('renders a warehouse selector for every receipt item', () => {
    const draft = mapDocumentDraft({
      ...draftResponse,
      data: {
        ...draftResponse.data,
        items: [
          draftResponse.data.items[0],
          { ...draftResponse.data.items[0], name: 'Гайка М8', warehouse_key: null, warehouse_name: null },
        ],
      },
    })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Склад, позиция 1')
    expect(html).toContain('Склад, позиция 2')
    expect(html).toContain('Основной склад')
  })

  it('renders one shared warehouse selector for schemas with a document-level warehouse', () => {
    const draft = mapDocumentDraft({
      ...draftResponse,
      data: {
        ...draftResponse.data,
        warehouse_mode: 'header',
        warehouse_key: 'warehouse-1',
        warehouse_name: 'Основной склад',
      },
    })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Склад для всех позиций')
    expect(html).toContain('Основной склад')
    expect(html).not.toContain('Склад, позиция 1')
  })
})

describe('document editor kinds', () => {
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
  const servicesKind = { ...saleKind, key: 'receipt_services', label: 'Поступление услуг (акт)', short_label: 'Акт', direction: 'purchase', items_part: 'Услуги', counterparty_label: 'Поставщик', organization_label: 'Организация-покупатель', uses_units: false }

  it('offers a select of kinds and names the parties after the kind of the document', () => {
    const draft = mapDocumentDraft({ ...draftResponse, kinds: [saleKind, servicesKind], data: { ...draftResponse.data, type: 'sale' } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).toContain('Вид документа')
    expect(html).toContain('Покупатель')
    expect(html).toContain('Организация-продавец')
  })

  it('does not show units for documents of services', () => {
    const draft = mapDocumentDraft({ ...draftResponse, kinds: [servicesKind], data: { ...draftResponse.data, type: 'receipt_services', unit_mode: 'none' } })
    const html = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)

    expect(html).not.toContain('Ед. изм.')
    expect(html).toContain('Поставщик')
  })
})
