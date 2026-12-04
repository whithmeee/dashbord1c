export const UNPAID_SALES_CHECK = 'unpaid_sales'
export const BALANCE_CHECKS = ['accounting_balances', 'negative_stock']

export type MonthCloseCheckStatus = 'ok' | 'warning' | 'critical'

export type MonthCloseCheck = {
  readonly key: string
  readonly label: string
  readonly count: number
  readonly status: MonthCloseCheckStatus
}

export type MonthCloseSummary = {
  readonly integrationId: number
  readonly month: string
  readonly generatedAt: string
  readonly documentsTotal: number
  readonly documentsFlagged: number
  readonly readiness: number
  readonly checks: readonly MonthCloseCheck[]
}

export type MonthCloseDocumentIssue = {
  readonly check: string
  readonly entity: string
  readonly entityLabel: string
  readonly refKey: string
  readonly number: string | null
  readonly date: string | null
  readonly amount: number | null
  readonly message: string
  readonly openUrl: string | null
}

export type MonthCloseTurnoverIssue = {
  readonly check: typeof UNPAID_SALES_CHECK
  readonly organizationKey: string
  readonly organization: string
  readonly counterpartyKey: string
  readonly counterparty: string
  readonly currencyKey: string
  readonly currency: string
  readonly shipped: number
  readonly paid: number
  readonly difference: number
}

export type MonthCloseIssue = MonthCloseDocumentIssue | MonthCloseTurnoverIssue

export type MonthCloseDetails = {
  readonly check: string
  readonly total: number
  readonly items: readonly MonthCloseIssue[]
}
