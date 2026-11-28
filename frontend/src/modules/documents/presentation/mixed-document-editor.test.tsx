import { renderToStaticMarkup } from 'react-dom/server'
import { expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { kindOf } from '../domain/document-kinds'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentEditor } from './document-editor'
import { DocumentPreview } from './document-preview'

it('shows the item types in both the editor and preview of a mixed document', () => {
  const data = mapDocumentDraft(draftResponse).data
  const mixed = {
    ...data,
    type: 'receipt_mixed',
    kinds: [{ ...kindOf(data), key: 'receipt_mixed', label: 'УПД, товары и услуги', mixedItems: true }],
    items: [
      { ...data.items[0], lineType: 'goods' as const },
      { ...data.items[0], name: 'Доставка', lineType: 'services' as const },
    ],
  }

  const editor = renderToStaticMarkup(<DocumentEditor data={mixed} disabled={false} onSave={() => undefined} />)
  const preview = renderToStaticMarkup(<DocumentPreview data={mixed} />)

  expect(editor).toContain('aria-label="Тип позиции 1"')
  expect(editor).toContain('aria-label="Тип позиции 2"')
  expect(preview).toContain(' · Товар')
  expect(preview).toContain('Доставка<small> · Услуга')
})
