import { useCallback, useEffect, useState } from 'react'
import { ApiError } from '../../../shared/api'
import { authSessionStore } from '../../auth/react/auth-runtime'
import { getSalesComparison, getSalesComparisonProducts } from '../adapters/http/http-sales-source'
import type { RequestOptions } from '../../../shared/api'
import type { SalesProductGrouping, SalesReport, SalesReportPeriod } from '../domain/financial-sales'

type Result<T> =
  | { readonly key: string; readonly status: 'success'; readonly data: T }
  | { readonly key: string; readonly status: 'error' }

export function useSalesComparison(report: SalesReport) {
  return useComparisonRequest(report, getSalesComparison)
}

export function useSalesComparisonProducts(report: SalesReport, grouping: SalesProductGrouping) {
  const load = useCallback((integrationId: number, period: SalesReportPeriod, currencyKey: string, options: RequestOptions) => (
    getSalesComparisonProducts(integrationId, period, currencyKey, options, grouping)
  ), [grouping])
  return useComparisonRequest(report, load, grouping)
}

function useComparisonRequest<T>(
  report: SalesReport,
  load: (integrationId: number, period: SalesReportPeriod, currencyKey: string, options: RequestOptions) => Promise<T>,
  grouping?: SalesProductGrouping,
) {
  const { integrationId, period, money } = report
  const currencyKey = money.currencyKey
  const from = period?.from
  const to = period?.to
  const key = from && to && currencyKey ? JSON.stringify([integrationId, from, to, currencyKey, grouping]) : null
  const [result, setResult] = useState<Result<T> | null>(null)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    if (!key || !from || !to || !currencyKey) return
    const controller = new AbortController()
    void load(integrationId, { from, to }, currencyKey, { signal: controller.signal })
      .then((data) => { if (!controller.signal.aborted) setResult({ key, status: 'success', data }) })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        if (error instanceof ApiError && error.status === 401) authSessionStore.expireSession()
        setResult({ key, status: 'error' })
      })
    return () => controller.abort()
  }, [attempt, integrationId, key, from, to, currencyKey, load])

  function retry() {
    setResult(null)
    setAttempt((current) => current + 1)
  }

  return { enabled: key !== null, result: result?.key === key ? result : null, retry }
}
