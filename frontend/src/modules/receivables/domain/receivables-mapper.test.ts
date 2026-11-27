import { describe, expect, it } from 'vitest'
import { receivablesDetailsResponse, receivablesSummaryResponse } from '../testing/receivables-fixture'
import { mapReceivablesDetails, mapReceivablesSummary } from './receivables-mapper'

describe('receivables mapper', () => {
  it('maps the summary into camel case domain values', () => {
    expect(mapReceivablesSummary(receivablesSummaryResponse)).toMatchObject({
      integrationId: 7,
      shipped: 2100000,
      paid: 1000000,
      outstanding: 1400000,
      debtorsTotal: 2,
      counterpartiesTotal: 4,
      checks: [{ key: 'unpaid', status: 'critical', count: 1 }, { key: 'partial' }, { key: 'overpaid', status: 'ok' }],
    })
  })

  it('maps the debt by age and the age split of a debtor', () => {
    expect(mapReceivablesSummary(receivablesSummaryResponse).aging).toMatchObject({
      asOf: '2026-10-31',
      complete: false,
      total: 1400000,
      buckets: [{ key: 'd0_30', amount: 300000 }, { key: 'd31_60' }, { key: 'd61_90' }, { key: 'd90_plus', label: 'Свыше 90 дней' }],
    })
    expect(mapReceivablesDetails({
      ...receivablesDetailsResponse,
      items: [{ ...receivablesDetailsResponse.items[0], buckets: { d31_60: 500, d90_plus: 600 } }],
    }).items[0].buckets).toEqual({ d31_60: 500, d90_plus: 600 })
  })

  it('maps a summary without the age split', () => {
    expect(mapReceivablesSummary({ ...receivablesSummaryResponse, aging: null }).aging).toBeUndefined()
  })

  it('maps debtor details with amounts', () => {
    expect(mapReceivablesDetails(receivablesDetailsResponse).items[0]).toMatchObject({
      counterparty: 'ООО Ромашка',
      shipped: 600000,
      paid: 200000,
      outstanding: 400000,
    })
  })

  it('rejects a summary with a non numeric amount', () => {
    expect(() => mapReceivablesSummary({ ...receivablesSummaryResponse, outstanding: 'many' })).toThrow('receivables.outstanding must be a number')
  })
})
