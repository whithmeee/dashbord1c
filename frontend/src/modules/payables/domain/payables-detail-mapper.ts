import type { PayablesContract, PayablesDocument, PayablesDocumentStatus, PayablesSupplierDetail } from './payables-detail'
import { mapAmounts, mapNotice } from './payables-mapper'
import { list, money, optionalMoney, optionalText, record, text } from './payables-reader'

const statuses: readonly PayablesDocumentStatus[] = ['overdue', 'today', 'future', 'unconfirmed']

export function mapPayablesSupplierDetail(value: unknown): PayablesSupplierDetail {
  const source = record(value, 'payablesSupplier')
  const supplier = record(source.supplier, 'payablesSupplier.supplier')

  return {
    supplier: {
      key: text(supplier.key, 'payablesSupplier.supplier.key'),
      name: text(supplier.name, 'payablesSupplier.supplier.name'),
      openUrl: optionalText(supplier.open_url, 'payablesSupplier.supplier.open_url'),
      ...mapAmounts(supplier, 'payablesSupplier.supplier'),
    },
    contracts: list(source.contracts, 'payablesSupplier.contracts').map(mapContract),
    notices: list(source.notices, 'payablesSupplier.notices').map(mapNotice),
  }
}

function mapContract(value: unknown, index: number): PayablesContract {
  const path = `payablesSupplier.contracts.${index}`
  const source = record(value, path)
  return {
    contract: optionalText(source.contract, `${path}.contract`),
    organization: optionalText(source.organization, `${path}.organization`),
    debt: money(source.debt, `${path}.debt`),
    advance: money(source.advance, `${path}.advance`),
    due: money(source.due, `${path}.due`),
    advanceNote: optionalText(source.advance_note, `${path}.advance_note`),
    missing: optionalText(source.missing, `${path}.missing`),
    documents: list(source.documents, `${path}.documents`).map((document, position) => mapDocument(document, `${path}.documents.${position}`)),
  }
}

function mapDocument(value: unknown, path: string): PayablesDocument {
  const source = record(value, path)
  const status = optionalText(source.status, `${path}.status`)
  if (status !== null && !statuses.includes(status as PayablesDocumentStatus)) throw new Error('Invalid payables response: unknown document status')

  return {
    document: text(source.document, `${path}.document`),
    openUrl: optionalText(source.open_url, `${path}.open_url`),
    remaining: money(source.remaining, `${path}.remaining`),
    documentAmount: optionalMoney(source.document_amount, `${path}.document_amount`),
    paid: optionalMoney(source.paid, `${path}.paid`),
    dueDate: optionalText(source.due_date, `${path}.due_date`),
    status: status as PayablesDocumentStatus | null,
  }
}
