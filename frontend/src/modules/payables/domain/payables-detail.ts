import type { PayablesAmounts, PayablesNotice } from './payables'

export type PayablesDocumentStatus = 'overdue' | 'today' | 'future' | 'unconfirmed'

export type PayablesDocument = {
  readonly document: string
  readonly openUrl: string | null
  readonly remaining: number
  readonly documentAmount: number | null
  readonly paid: number | null
  readonly dueDate: string | null
  readonly status: PayablesDocumentStatus | null
}

export type PayablesContract = {
  readonly contract: string | null
  readonly organization: string | null
  readonly debt: number
  readonly advance: number
  readonly due: number
  readonly advanceNote: string | null
  readonly missing: string | null
  readonly documents: readonly PayablesDocument[]
}

export type PayablesSupplierDetail = {
  readonly supplier: PayablesAmounts & {
    readonly key: string
    readonly name: string
    readonly openUrl: string | null
  }
  readonly contracts: readonly PayablesContract[]
  readonly notices: readonly PayablesNotice[]
}
