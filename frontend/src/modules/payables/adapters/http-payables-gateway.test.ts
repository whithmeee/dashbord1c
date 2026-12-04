import { describe, expect, it, vi } from 'vitest'
import type { ApiClient } from '../../../shared/api'
import type { PayablesQuery } from '../domain/payables'
import { payablesReportResponse, payablesSupplierResponse } from '../testing/payables-fixture'
import { createHttpPayablesGateway, payablesExportUrl } from './http-payables-gateway'

const query: PayablesQuery = { integrationId: 7, date: '2026-11-30', organization: 'org-1', search: ' Поставщик ', sort: 'overdue', direction: 'desc', page: 2 }

describe('http payables gateway', () => {
  it('requests the report with every filter, the page and the refresh flag', async () => {
    const get = vi.fn().mockResolvedValue(payablesReportResponse)

    await createHttpPayablesGateway({ get } as unknown as ApiClient).report(query, true)

    const url = new URL(get.mock.calls[0][0], 'https://app.test')
    expect(url.pathname).toBe('/api/payables')
    expect(Object.fromEntries(url.searchParams)).toEqual({
      integration_id: '7', date: '2026-11-30', organization: 'org-1', search: 'Поставщик', sort: 'overdue', direction: 'desc', page: '2', refresh: '1',
    })
  })

  it('omits an empty organization and search from the request', async () => {
    const get = vi.fn().mockResolvedValue(payablesReportResponse)

    await createHttpPayablesGateway({ get } as unknown as ApiClient).report({ ...query, organization: undefined, search: '' }, false)

    const params = new URL(get.mock.calls[0][0], 'https://app.test').searchParams
    expect(params.has('organization')).toBe(false)
    expect(params.has('search')).toBe(false)
    expect(params.has('refresh')).toBe(false)
  })

  it('requests the supplier card within the same organization and date', async () => {
    const get = vi.fn().mockResolvedValue(payablesSupplierResponse)

    await createHttpPayablesGateway({ get } as unknown as ApiClient).supplier(query, 'supplier-1')

    const url = new URL(get.mock.calls[0][0], 'https://app.test')
    expect(url.pathname).toBe('/api/payables/suppliers/supplier-1')
    expect(url.searchParams.get('organization')).toBe('org-1')
    expect(url.searchParams.get('date')).toBe('2026-11-30')
  })

  it('builds the Excel link from the filters without the page', () => {
    const url = new URL(payablesExportUrl(query, 'https://api.example.com'))

    expect(url.origin + url.pathname).toBe('https://api.example.com/api/payables/export')
    expect(url.searchParams.get('search')).toBe('Поставщик')
    expect(url.searchParams.get('sort')).toBe('overdue')
    expect(url.searchParams.has('page')).toBe(false)
  })
})
