import { api, type ApiClient, type RequestOptions } from '../../../../shared/api'
import { mapSalesComparison, mapSalesReport } from '../../domain/financial-sales-mapper'
import type { SalesComparison, SalesReport, SalesReportPeriod } from '../../domain/financial-sales'

export type SalesReportQuery = {
  integrationId: number
  months: 3 | 6
  currencyKey?: string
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
  const params = new URLSearchParams({
    integration_id: String(integrationId),
    from: period.from,
    to: period.to,
    currency_key: currencyKey,
  })
  return mapSalesComparison(await api.get<unknown>(`/cabinet/finance/sales/comparison?${params.toString()}`, options))
}
