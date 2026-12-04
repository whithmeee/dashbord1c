import { describe, expect, it, vi } from 'vitest'
import type { PayablesGateway } from '../adapters/http-payables-gateway'
import type { PayablesQuery } from '../domain/payables'
import { mapPayablesReport } from '../domain/payables-mapper'
import { payablesReportResponse } from '../testing/payables-fixture'
import { createPayablesStore } from './payables-store'

const query: PayablesQuery = { integrationId: 7, date: '2026-11-30', search: '', sort: 'due', direction: 'desc', page: 1 }
const report = mapPayablesReport(payablesReportResponse)

function gateway(report: PayablesGateway['report']): PayablesGateway {
  return { report, supplier: vi.fn() }
}

describe('payables store', () => {
  it('keeps the previous report while the next one loads and refreshes with the same filters', async () => {
    const load = vi.fn().mockResolvedValue(report)
    const store = createPayablesStore(gateway(load), { expireSession: vi.fn() })

    await store.load(query)
    const pending = store.load({ ...query, search: 'иван' })

    expect(store.getSnapshot()).toMatchObject({ status: 'loading', previous: report })
    await pending
    await store.refresh()

    expect(load).toHaveBeenLastCalledWith({ ...query, search: 'иван' }, true, expect.anything())
    expect(store.getSnapshot()).toMatchObject({ status: 'success', report })
  })

  it('shows an error instead of an empty debt when 1C is unavailable', async () => {
    const store = createPayablesStore(gateway(vi.fn().mockRejectedValue(new Error('Не удалось подключиться к базе 1С.'))), { expireSession: vi.fn() })

    await store.load(query)

    expect(store.getSnapshot()).toMatchObject({ status: 'error', query })
  })

  it('ignores a stale answer after a newer request', async () => {
    let finishFirst: (value: typeof report) => void = () => undefined
    const load = vi.fn()
      .mockImplementationOnce(() => new Promise((resolve) => { finishFirst = resolve }))
      .mockResolvedValueOnce({ ...report, total: 1 })
    const store = createPayablesStore(gateway(load), { expireSession: vi.fn() })

    const first = store.load(query)
    await store.load({ ...query, page: 2 })
    finishFirst(report)
    await first

    expect(store.getSnapshot()).toMatchObject({ status: 'success', report: { total: 1 } })
  })

  it('expires the session on 401', async () => {
    const expireSession = vi.fn()
    const store = createPayablesStore(gateway(vi.fn().mockRejectedValue(Object.assign(new Error('x'), { status: 401 }))), { expireSession })

    await store.load(query)

    expect(expireSession).toHaveBeenCalledOnce()
    expect(store.getSnapshot()).toEqual({ status: 'idle' })
  })
})
