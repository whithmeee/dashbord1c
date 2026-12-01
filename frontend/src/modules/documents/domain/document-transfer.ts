import { nullableString, record, string } from './document-draft-reader'

export const STOCK_TRANSFER = 'stock_transfer'

export type DocumentTransfer = {
  readonly sourceKey: string | null
  readonly destinationKey: string | null
  readonly sourceName: string
  readonly destinationName: string
}

export const emptyTransfer: DocumentTransfer = { sourceKey: null, destinationKey: null, sourceName: '', destinationName: '' }

export function readDocumentTransfer(value: unknown): DocumentTransfer {
  const path = 'document.data.transfer'
  const source = record(value, path)
  return {
    sourceKey: nullableString(source.source_key, path + '.source_key'),
    destinationKey: nullableString(source.destination_key, path + '.destination_key'),
    sourceName: string(source.source_name, path + '.source_name'),
    destinationName: string(source.destination_name, path + '.destination_name'),
  }
}

export function transferRequest(transfer: DocumentTransfer) {
  return {
    source_key: transfer.sourceKey,
    destination_key: transfer.destinationKey,
    source_name: transfer.sourceName,
    destination_name: transfer.destinationName,
  }
}
