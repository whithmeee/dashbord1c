import { api, type ApiClient, type RequestOptions } from '../../../../shared/api'
import { mapSalesComparison, mapSalesComparisonProducts, mapSalesReport } from '../../domain/financial-sales-mapper'
import type { SalesChangeRanking, SalesComparison, SalesMonths, SalesProductGrouping, SalesReport, SalesReportPeriod } from '../../domain/financial-sales'

export type SalesReportQuery = {
  integrationId: number
  months: SalesMonths
  currencyKey?: string
  period?: SalesReportPeriod
}

export interface SalesSource {
  get(query: SalesReportQuery, options?: RequestOptions): Promise<SalesReport>
}

export function createHttpSalesSource(client: ApiClient): SalesSource {
  return {
    async get(query, options = {}): Promise<SalesReport> {
      const params = new URLSearchParams({
        integration_id: String(query.integrationId),
        months: String(query.months),
      })
      if (query.currencyKey) params.set('currency_key', query.currencyKey)
      if (query.period) {
        params.set('from', query.period.from)
        params.set('to', query.period.to)
      }
      const response = await client.get<unknown>(`/cabinet/finance/sales?${params.toString()}`, options)
      return mapSalesReport(response)
    },
  }
}

export const salesSource = createHttpSalesSource(api)

export async function getSalesComparison(
  integrationId: number,
  period: SalesReportPeriod,
  currencyKey: string,
  options: RequestOptions,
): Promise<SalesComparison> {
  return mapSalesComparison(await api.get<unknown>(comparisonUrl(integrationId, period, currencyKey, 'summary'), options))
}

export async function getSalesComparisonProducts(
  integrationId: number,
  period: SalesReportPeriod,
  currencyKey: string,
  options: RequestOptions,
  grouping: SalesProductGrouping,
): Promise<SalesChangeRanking | null> {
  return mapSalesComparisonProducts(await api.get<unknown>(comparisonUrl(integrationId, period, currencyKey, 'products', grouping), options), grouping)
}

function comparisonUrl(integrationId: number, period: SalesReportPeriod, currencyKey: string, section: 'summary' | 'products', grouping?: SalesProductGrouping) {
  const params = new URLSearchParams({
    integration_id: String(integrationId),
    from: period.from,
    to: period.to,
    currency_key: currencyKey,
    section,
  })
  if (grouping) params.set('group_by', grouping)
  return `/cabinet/finance/sales/comparison?${params.toString()}`
}
