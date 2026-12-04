import { useEffect, useState } from 'react'
import { describeError } from '../../../shared/api'
import { payablesGateway } from '../adapters/http-payables-gateway'
import type { PayablesQuery } from '../domain/payables'
import type { PayablesSupplierDetail } from '../domain/payables-detail'

export type SupplierDetailState =
  | { readonly status: 'loading' }
  | { readonly status: 'success'; readonly detail: PayablesSupplierDetail }
  | { readonly status: 'error'; readonly message: string }

export function useSupplierDetail(query: PayablesQuery, supplierKey: string) {
  const [attempt, setAttempt] = useState(0)
  const [loaded, setLoaded] = useState<{ attempt: number; state: SupplierDetailState }>()
  const { integrationId, date, organization } = query

  useEffect(() => {
    const controller = new AbortController()
    const request = { integrationId, date, organization, search: '', sort: 'due', direction: 'desc', page: 1 } as const
    void payablesGateway.supplier(request, supplierKey, { signal: controller.signal }).then(
      (detail) => { if (!controller.signal.aborted) setLoaded({ attempt, state: { status: 'success', detail } }) },
      (error: unknown) => { if (!controller.signal.aborted) setLoaded({ attempt, state: { status: 'error', message: describeError(error) } }) },
    )

    return () => controller.abort()
  }, [integrationId, date, organization, supplierKey, attempt])

  return {
    state: loaded?.attempt === attempt ? loaded.state : ({ status: 'loading' } as const),
    retry: () => setAttempt((current) => current + 1),
  }
}
