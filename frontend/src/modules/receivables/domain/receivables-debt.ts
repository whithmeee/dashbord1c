export type BuyerSettlement = {
  readonly debt: number
  readonly advance: number
  readonly due: number
  readonly asOf: string
}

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
  settlement?: BuyerSettlement
}

export type DebtDocument = {
  direction: 'shipped' | 'paid'
  date: string
  number: string
  amount: number
  openUrl: string | null
  settlement?: BuyerSettlement
}

export type DebtPage<T> = {
  readonly total: number
  readonly page: number
  readonly pageSize: number
  readonly items: readonly T[]
}

export type ReceivablesDebt = DebtPage<DebtPosition> & { outstanding: number }
export type ReceivablesDebtDocuments = DebtPage<DebtDocument> & { state: 'available' | 'unavailable' | 'changed' }
