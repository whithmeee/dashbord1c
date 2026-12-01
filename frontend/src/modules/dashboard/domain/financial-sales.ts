export type SalesReportPeriod = { from: string; to: string }

export type SalesMonths = 1 | 3 | 6 | 12

export type SalesChange = {
  readonly currentAmount: number
  readonly previousAmount: number
  readonly changeAmount: number
  readonly changePercent: number | null
}

export type SalesChangeDriver = SalesChange & { readonly key: string; readonly name: string }

export type SalesProductGrouping = 'group' | 'product'

export type SalesChangeRanking = {
  readonly up: readonly SalesChangeDriver[]
  readonly down: readonly SalesChangeDriver[]
  readonly coveragePercent?: number
}

export type SalesComparison =
  | { readonly status: 'empty_period' }
  | (SalesChange & {
    readonly status: 'available'
    readonly currentPeriod: SalesReportPeriod
    readonly previousPeriod: SalesReportPeriod
    readonly buyers: SalesChangeRanking
    readonly productGroups: SalesChangeRanking | null
  })

export type SalesReportMoney = {
  currencyKey: string | null
  currency: string | null
  currencyStatus: string
  amountScale: number | null
  unit: string
}

export type CurrencyOption = { key: string; name: string; documentCount: number }
export type MonthlyAmount = { period: string; amount: number; documentCount: number }
export type RankedAmount = { key: string; name: string; amount: number; documentCount: number }

export type SalesReport = {
  integrationId: number
  availablePeriod: { to: string } | null
  period: SalesReportPeriod | null
  financialStatus: 'available' | 'empty'
  financialStatusCode: string | null
  money: SalesReportMoney
  currencies: readonly CurrencyOption[]
  metrics: { salesDocuments: number; customers: number; organizations: number }
  monthly: readonly MonthlyAmount[]
  customers: readonly RankedAmount[]
  organizations: readonly RankedAmount[]
  receipts: readonly MonthlyAmount[]
  payments: readonly MonthlyAmount[]
  totalAmount: number
}
