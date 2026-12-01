import type { BuyerSettlement } from './receivables-debt'
import type { MonthCloseCheck } from '../../month-close/domain/month-close'

export type ReceivablesCheck = MonthCloseCheck

export type ReceivablesBucket = {
  readonly key: string
  readonly label: string
  readonly amount: number
}

export type ReceivablesAging = {
  readonly asOf: string
  readonly complete: boolean
  readonly months: number
  readonly total: number
  readonly debtors: number
  readonly buckets: readonly ReceivablesBucket[]
}

export type ReceivablesSummary = {
  readonly aging?: ReceivablesAging
  readonly integrationId: number
  readonly month: string
  readonly generatedAt: string
  readonly snapshotId?: string
  readonly basis?: 'settlements'
  readonly shipped: number
  readonly paid: number
  readonly outstanding: number
  readonly debtorsTotal: number
  readonly counterpartiesTotal: number
  readonly checks: readonly ReceivablesCheck[]
}

export type ReceivablesIssue = {
  readonly check: string
  readonly counterpartyKey: string
  readonly counterparty: string
  readonly shipped: number
  readonly paid: number
  readonly outstanding: number
  readonly message: string
  readonly openUrl: string | null
  readonly settlement?: BuyerSettlement
  readonly buckets?: Readonly<Record<string, number>>
}

export type ReceivablesDetails = {
  readonly check: string
  readonly total: number
  readonly items: readonly ReceivablesIssue[]
}
