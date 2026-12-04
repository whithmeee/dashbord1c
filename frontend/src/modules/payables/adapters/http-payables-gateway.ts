import { api, type ApiClient, type RequestOptions } from '../../../shared/api'
import { buildApiUrl, resolveApiBaseUrl } from '../../../shared/api/api-config'
import { mapPayablesSupplierDetail } from '../domain/payables-detail-mapper'
import type { PayablesSupplierDetail } from '../domain/payables-detail'
import { mapPayablesReport } from '../domain/payables-mapper'
import type { PayablesQuery, PayablesReport } from '../domain/payables'

export interface PayablesGateway {
  report(query: PayablesQuery, refresh: boolean, options?: RequestOptions): Promise<PayablesReport>
  supplier(query: PayablesQuery, supplierKey: string, options?: RequestOptions): Promise<PayablesSupplierDetail>
}

export function createHttpPayablesGateway(client: ApiClient): PayablesGateway {
  return {
    async report(query, refresh, options = {}) {
      const params = filterParams(query)
      params.set('page', String(query.page))
      if (refresh) params.set('refresh', '1')

      return mapPayablesReport(await client.get<unknown>(`/api/payables?${params}`, options))
    },
    async supplier(query, supplierKey, options = {}) {
      const params = filterParams(query)

      return mapPayablesSupplierDetail(await client.get<unknown>(`/api/payables/suppliers/${encodeURIComponent(supplierKey)}?${params}`, options))
    },
  }
}

export const payablesGateway = createHttpPayablesGateway(api)

export function payablesExportUrl(query: PayablesQuery, baseUrl = resolveApiBaseUrl(import.meta.env.VITE_API_BASE_URL)): string {
  return buildApiUrl(baseUrl, `/api/payables/export?${filterParams(query)}`)
}

function filterParams(query: PayablesQuery): URLSearchParams {
  const params = new URLSearchParams({ integration_id: String(query.integrationId), date: query.date })
  if (query.organization) params.set('organization', query.organization)
  if (query.search.trim() !== '') params.set('search', query.search.trim())
  params.set('sort', query.sort)
  params.set('direction', query.direction)

  return params
}
