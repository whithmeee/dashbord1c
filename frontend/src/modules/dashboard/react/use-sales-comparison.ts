import { useEffect, useState } from 'react'
import { ApiError } from '../../../shared/api'
import { authSessionStore } from '../../auth/react/auth-runtime'
import { getSalesComparison } from '../adapters/http/http-sales-source'
import type { SalesComparison, SalesReport } from '../domain/financial-sales'

type Result = { readonly key: string; readonly data: SalesComparison | null }

export function useSalesComparison(report: SalesReport) {
  const { integrationId, period, money } = report
  const currencyKey = money.currencyKey
  const from = period?.from
  const to = period?.to
  const key = from && to && currencyKey ? JSON.stringify([integrationId, from, to, currencyKey]) : null
  const [result, setResult] = useState<Result | null>(null)

  useEffect(() => {
    if (!key || !from || !to || !currencyKey) return
    const controller = new AbortController()
    void getSalesComparison(integrationId, { from, to }, currencyKey, { signal: controller.signal })
      .then((data) => { if (!controller.signal.aborted) setResult({ key, data }) })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        if (error instanceof ApiError && error.status === 401) authSessionStore.expireSession()
        setResult({ key, data: null })
      })
    return () => controller.abort()
  }, [integrationId, key, from, to, currencyKey])

  return { enabled: key !== null, result: result?.key === key ? result : null }
}
