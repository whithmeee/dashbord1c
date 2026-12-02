import { api } from '../../../../shared/api'

export type RichStonePeriod = { from: string; to: string }

export type RichStoneMetric = {
  metricId: string
  version: number
  label: string
  source: string | null
  status: 'available' | 'empty' | 'partial' | 'unavailable' | 'error'
  completeness: 'complete' | 'partial' | 'unknown'
  value: number | null
  unit: string | null
  currency: string | null
  reason: string | null
  period: RichStonePeriod
  fetchedAt: string
  rows: { id: string; number: string; date: string }[]
}

export type RichStoneCard = {
  id: 'losses' | 'profit' | 'payments' | 'returns' | 'expenses' | 'products' | 'employees' | 'offices' | 'quality'
  title: string
  metrics: RichStoneMetric[]
}

export type RichStoneSnapshot = {
  organization: string
  period: RichStonePeriod
  fetchedAt: string
  cards: RichStoneCard[]
}

function url(integrationId: number, filters: Record<string, string> = {}) {
  const params = new URLSearchParams({ integration_id: String(integrationId), ...filters })
  return `/cabinet/finance/rich-stone?${params}`
}

export function getRichStoneOrganizations(integrationId: number, signal: AbortSignal) {
  return api.get<{ organizations: Record<string, string> }>(url(integrationId), { signal })
}

export function getRichStoneSnapshot(
  integrationId: number,
  organization: string,
  month: string,
  refresh: boolean,
  signal: AbortSignal,
) {
  return api.get<RichStoneSnapshot>(url(integrationId, {
    organization,
    month,
    ...(refresh ? { refresh: '1' } : {}),
  }), { signal })
}
