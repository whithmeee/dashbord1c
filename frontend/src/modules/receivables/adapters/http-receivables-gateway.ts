import { api, type ApiClient } from '../../../shared/api'
import { buildApiUrl, resolveApiBaseUrl } from '../../../shared/api/api-config'
import type { PeriodReportGateway } from '../../../shared/period-report/period-report-store'
import type { ReceivablesDetails, ReceivablesSummary } from '../domain/receivables'
import { mapReceivablesDebt, mapReceivablesDebtDocuments, mapReceivablesDetails, mapReceivablesSummary } from '../domain/receivables-mapper'

export type ReceivablesGateway = PeriodReportGateway<ReceivablesSummary, ReceivablesDetails>

export function createHttpReceivablesGateway(client: ApiClient): ReceivablesGateway {
  return {
    async summary(integrationId, month, refresh, options = {}) {
      const refreshQuery = refresh ? '&refresh=1' : ''
      const response = await client.get<unknown>(
        `/api/receivables?integration_id=${integrationId}&month=${encodeURIComponent(month)}${refreshQuery}`,
        options,
      )
      return mapReceivablesSummary(response)
    },
    async details(integrationId, month, check, options = {}) {
      const response = await client.get<unknown>(
        `/api/receivables/checks/${encodeURIComponent(check)}?integration_id=${integrationId}&month=${encodeURIComponent(month)}`,
        options,
      )
      return mapReceivablesDetails(response)
    },
  }
}

export const receivablesGateway = createHttpReceivablesGateway(api)

export const receivablesDebtGateway = {
  async positions(integrationId: number, month: string, snapshotId: string, page: number, signal: AbortSignal) {
    return mapReceivablesDebt(await api.get<unknown>(debtUrl(integrationId, month, snapshotId, page), { signal }))
  },
  async documents(integrationId: number, month: string, snapshotId: string, buyer: string, page: number, signal: AbortSignal) {
    return mapReceivablesDebtDocuments(await api.get<unknown>(debtUrl(integrationId, month, snapshotId, page, buyer), { signal }))
  },
}

function debtUrl(integrationId: number, month: string, snapshotId: string, page: number, buyer?: string): string {
  const path = buyer ? `/api/receivables/debt/${encodeURIComponent(buyer)}/documents` : '/api/receivables/debt'
  const query = new URLSearchParams({ integration_id: String(integrationId), month, snapshot_id: snapshotId, page: String(page) })

  return `${path}?${query}`
}

export function receivablesExportUrl(
  integrationId: number,
  month: string,
  baseUrl = resolveApiBaseUrl(import.meta.env.VITE_API_BASE_URL),
): string {
  return buildApiUrl(baseUrl, `/api/receivables/export?integration_id=${integrationId}&month=${encodeURIComponent(month)}`)
}

export function receivablesCheckExportUrl(
  integrationId: number,
  month: string,
  check: string,
  baseUrl = resolveApiBaseUrl(import.meta.env.VITE_API_BASE_URL),
): string {
  return buildApiUrl(baseUrl, `/api/receivables/checks/${encodeURIComponent(check)}/export?integration_id=${integrationId}&month=${encodeURIComponent(month)}`)
}
