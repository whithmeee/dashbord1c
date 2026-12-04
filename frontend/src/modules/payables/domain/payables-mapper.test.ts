import { describe, expect, it } from 'vitest'
import { payablesReportResponse, payablesSupplierResponse } from '../testing/payables-fixture'
import { mapPayablesSupplierDetail } from './payables-detail-mapper'
import { mapPayablesReport } from './payables-mapper'

describe('payables mapper', () => {
  it('turns decimal strings into numbers and keeps terms next to the amount to pay', () => {
    const report = mapPayablesReport(payablesReportResponse)

    expect(report.summary).toEqual({ suppliers: 2, debt: 350, advance: 50, due: 300, overdue: 100, today: 50, future: 30, unconfirmed: 120 })
    expect(report.items[0]).toMatchObject({ key: 'supplier-1', name: 'ООО Поставщик', due: 200, overdue: 100, unconfirmed: 20 })
    expect(report.items[1].openUrl).toBeNull()
    expect(report.organizations).toHaveLength(2)
    expect(report.notices[0].code).toBe('terms_partial')
  })

  it('rejects an amount that is not a decimal string', () => {
    const broken = { ...payablesReportResponse, summary: { ...payablesReportResponse.summary, due: 300 } }

    expect(() => mapPayablesReport(broken)).toThrow('payables.summary.due must be a decimal string')
  })

  it('rejects an unknown configuration', () => {
    expect(() => mapPayablesReport({ ...payablesReportResponse, configuration: 'erp' })).toThrow('unknown configuration')
  })

  it('maps contracts, documents with a confirmed payment and the missing breakdown reason', () => {
    const detail = mapPayablesSupplierDetail(payablesSupplierResponse)

    expect(detail.contracts[0].documents[0]).toMatchObject({ remaining: 120, documentAmount: 200, paid: 80, dueDate: '2026-11-20', status: 'overdue' })
    expect(detail.contracts[1].contract).toBeNull()
    expect(detail.contracts[1].missing).toContain('документальную разбивку подтвердить нельзя')
  })

  it('rejects an unknown document status', () => {
    const broken = structuredClone(payablesSupplierResponse)
    broken.contracts[0].documents[0].status = 'soon'

    expect(() => mapPayablesSupplierDetail(broken)).toThrow('unknown document status')
  })
})
