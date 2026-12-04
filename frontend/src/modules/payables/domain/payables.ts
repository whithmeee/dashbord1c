export type PayablesSortKey = 'name' | 'debt' | 'advance' | 'due' | 'overdue' | 'today' | 'future' | 'unconfirmed'

export type PayablesSortDirection = 'asc' | 'desc'

export type PayablesQuery = {
  readonly integrationId: number
  readonly date: string
  readonly organization?: string
  readonly search: string
  readonly sort: PayablesSortKey
  readonly direction: PayablesSortDirection
  readonly page: number
}

export type PayablesTerms = {
  readonly overdue: number
  readonly today: number
  readonly future: number
  readonly unconfirmed: number
}

export type PayablesAmounts = PayablesTerms & {
  readonly debt: number
  readonly advance: number
  readonly due: number
}

export type PayablesSummary = PayablesAmounts & { readonly suppliers: number }

export type PayablesSupplier = PayablesAmounts & {
  readonly key: string
  readonly name: string
  readonly openUrl: string | null
}

export type PayablesNotice = { readonly code: string; readonly message: string }

export type PayablesOrganization = { readonly id: string; readonly name: string }

export type PayablesReport = {
  readonly asOf: string
  readonly generatedAt: string
  readonly configuration: 'accounting' | 'unf'
  readonly organization: string | null
  readonly organizations: readonly PayablesOrganization[]
  readonly notices: readonly PayablesNotice[]
  readonly termsAvailable: boolean
  readonly summary: PayablesSummary
  readonly selection: PayablesSummary
  readonly total: number
  readonly page: number
  readonly pageSize: number
  readonly items: readonly PayablesSupplier[]
}
