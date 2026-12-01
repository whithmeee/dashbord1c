import { renderToStaticMarkup } from 'react-dom/server'
import { expect, it } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentEditor } from './document-editor'
import { DocumentPreview } from './document-preview'

it('shows both warehouses and quantities without sale fields', () => {
  const data = {
    ...mapDocumentDraft(draftResponse).data,
    type: 'stock_transfer',
    transfer: { sourceKey: 'from', destinationKey: 'to', sourceName: 'Основной', destinationName: 'Резервный' },
    warehouses: [{ key: 'from', name: 'Основной' }, { key: 'to', name: 'Резервный' }],
  }
  const editor = renderToStaticMarkup(<DocumentEditor data={data} disabled={false} onSave={() => undefined} />)
  const preview = renderToStaticMarkup(<DocumentPreview data={data} />)

  expect(editor).toContain('aria-label="Склад-отправитель"')
  expect(editor).toContain('aria-label="Склад-получатель"')
  expect(editor).toContain('Количество')
  expect(editor).not.toContain('>Цена<')
  expect(editor).not.toContain('>Поставщик<')
  expect(preview).toContain('Основной')
  expect(preview).toContain('Резервный')
  expect(preview).not.toContain('Итого с НДС')
})
