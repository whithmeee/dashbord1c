import { renderToStaticMarkup } from 'react-dom/server'
import { describe, expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentEditor } from './document-editor'
import { DocumentPreview } from './document-preview'

describe('cash order draft', () => {
  it('shows the cash desk and header fields without inventory rows', () => {
    const kind = {
      key: 'cash_receipt',
      label: 'Приходный кассовый ордер',
      short_label: 'ПКО',
      direction: 'sale',
      items_part: null,
      counterparty_label: 'Принято от',
      organization_label: 'Организация',
      uses_units: false,
      uses_warehouse: false,
      has_items: false,
      vat_total: true,
    }
    const draft = mapDocumentDraft({
      ...draftResponse,
      profile: 'unf',
      kinds: [kind],
      data: {
        ...draftResponse.data,
        type: 'cash_receipt',
        items: [],
        warehouse_mode: 'none',
        cash: {
          cash_key: 'cash-1',
          cash_name: 'Основная касса',
          options: [{ key: 'cash-1', name: 'Основная касса' }],
          base: 'Оплата от покупателя',
          purpose: '',
          application: '',
          vat_rate: '20%',
          operation: 'customer_payment',
        },
      },
    })
    const editor = renderToStaticMarkup(<DocumentEditor data={draft.data} disabled={false} onSave={() => undefined} />)
    const preview = renderToStaticMarkup(<DocumentPreview data={draft.data} />)

    expect(editor).toContain('aria-label="Касса"')
    expect(editor).toContain('Сумма НДС')
    expect(preview).toContain('Приходный кассовый ордер')
    expect(preview).toContain('Основная касса')
    expect(preview).not.toContain('Позиции документа')
  })
})
