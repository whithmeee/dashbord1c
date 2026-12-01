export type DebtPosition = {
  key: string
  name: string
  opening: number | null
  shipped: number
  paid: number
  excludedNegative: number
  outstanding: number
  reason: string
  openUrl: string | null
}

export type DebtDocument = {
  direction: 'shipped' | 'paid'
  date: string
  number: string
  amount: number
  openUrl: string | null
}

export type DebtPage<T> = {
  readonly total: number
  readonly page: number
  readonly pageSize: number
  readonly items: readonly T[]
}

export type ReceivablesDebt = DebtPage<DebtPosition> & { outstanding: number }
export type ReceivablesDebtDocuments = DebtPage<DebtDocument> & { state: 'available' | 'unavailable' | 'changed' }
