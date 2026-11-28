import { array, choice, number, record, string } from './document-draft-reader'

export type ReconciliationSide = 'sender' | 'recipient'

export function readReconciliation(value: unknown) {
  const source = record(value, 'reconciliation')
  const text = (key: string) => string(source[key], `reconciliation.${key}`)
  const amount = (key: string) => number(source[key], `reconciliation.${key}`)

  return {
    side: source.side == null ? null : choice(source.side, ['sender', 'recipient'], 'reconciliation.side'),
    sender: string(record(source.sender, 'reconciliation.sender').name, 'reconciliation.sender.name'),
    recipient: string(record(source.recipient, 'reconciliation.recipient').name, 'reconciliation.recipient.name'),
    from: text('from'),
    to: text('to'),
    currency: text('currency'),
    openingDebit: amount('opening_debit'),
    openingCredit: amount('opening_credit'),
    turnoverDebit: amount('turnover_debit'),
    turnoverCredit: amount('turnover_credit'),
    closingDebit: amount('closing_debit'),
    closingCredit: amount('closing_credit'),
    rows: array(source.rows, 'reconciliation.rows').map(readOperation),
  }
}

function readOperation(value: unknown) {
  const source = record(value, 'reconciliation.row')
  const text = (key: string) => string(source[key], `reconciliation.row.${key}`)
  return {
    date: text('date'),
    documentDate: text('document_date'),
    documentNumber: text('document_number'),
    documentName: text('document_name'),
    description: text('description'),
    contract: text('contract'),
    debit: number(source.debit, 'reconciliation.row.debit'),
    credit: number(source.credit, 'reconciliation.row.credit'),
  }
}

export type DocumentReconciliation = ReturnType<typeof readReconciliation>
