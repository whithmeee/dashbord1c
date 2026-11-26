import { array, nullableString, record, string } from './document-draft-reader'

export type DocumentCash = {
  readonly base: string
  readonly purpose: string
  readonly application: string
  readonly vatRate: string
  readonly operation: string
  readonly cashKey: string | null
  readonly cashName: string | null
  readonly options: readonly { readonly key: string; readonly name: string }[]
}

export const emptyDocumentCash: DocumentCash = {
  base: '',
  purpose: '',
  application: '',
  vatRate: '',
  operation: '',
  cashKey: null,
  cashName: null,
  options: [],
}

export function cashOperation(type: string): { value: string; label: string } | undefined {
  if (type === 'cash_receipt') return { value: 'customer_payment', label: 'Оплата от покупателя' }
  if (type === 'cash_expense') return { value: 'supplier_payment', label: 'Оплата поставщику' }
}

export function readDocumentCash(value: unknown): DocumentCash | undefined {
  if (value === undefined || value === null) return undefined
  const source = record(value, 'document.data.cash')
  const options = source.options === undefined ? [] : array(source.options, 'document.data.cash.options')

  return {
    base: string(source.base, 'document.data.cash.base'),
    purpose: string(source.purpose, 'document.data.cash.purpose'),
    application: string(source.application, 'document.data.cash.application'),
    vatRate: string(source.vat_rate, 'document.data.cash.vat_rate'),
    operation: string(source.operation, 'document.data.cash.operation'),
    cashKey: nullableString(source.cash_key, 'document.data.cash.cash_key'),
    cashName: source.cash_name === undefined ? null : nullableString(source.cash_name, 'document.data.cash.cash_name'),
    options: options.map((entry, index) => {
      const path = `document.data.cash.options.${index}`
      const item = record(entry, path)
      return { key: string(item.key, `${path}.key`), name: string(item.name, `${path}.name`) }
    }),
  }
}

export function cashRequest(cash: DocumentCash) {
  return {
    base: cash.base,
    purpose: cash.purpose,
    application: cash.application,
    vat_rate: cash.vatRate,
    operation: cash.operation,
    cash_key: cash.cashKey,
  }
}
