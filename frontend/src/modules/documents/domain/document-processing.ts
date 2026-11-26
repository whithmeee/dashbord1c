import type { DocumentData, DocumentDraft, DocumentParty } from './document-draft'

export const processingStatuses = ['queued', 'processing', 'retry_wait', 'completed', 'failed'] as const

export function isDocumentProcessing(document: DocumentDraft): boolean {
  return document.processingStatus === 'queued' || document.processingStatus === 'processing' || document.processingStatus === 'retry_wait'
}

export function isDocumentProcessed(document: DocumentDraft): boolean {
  return document.processingStatus === undefined || document.processingStatus === 'completed'
}

const emptyParty: DocumentParty = {
  name: '',
  inn: '',
  kpp: '',
  refKey: null,
  catalogName: null,
  chosenKey: null,
  candidates: [],
  match: 'missing',
}

export const emptyDocumentData: DocumentData = {
  type: '',
  kinds: [],
  number: '',
  date: '',
  counterparty: emptyParty,
  buyer: emptyParty,
  contract: { number: '', date: '', refKey: null, chosenKey: null, candidates: [], match: 'missing' },
  baseDocument: { number: '', date: '', refKey: null, chosenKey: null, candidates: [], match: 'missing' },
  vatTotal: 0,
  items: [],
  units: [],
  unitMode: 'none',
  warehouses: [],
  warehouseMode: 'none',
  warehouseKey: null,
  warehouseName: null,
  total: 0,
}
