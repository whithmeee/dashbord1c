import type { ApiError } from '../../../shared/api'
import type { PayablesGateway } from '../adapters/http-payables-gateway'
import type { PayablesQuery, PayablesReport } from '../domain/payables'

export type PayablesState =
  | { readonly status: 'idle' }
  | { readonly status: 'loading'; readonly query: PayablesQuery; readonly previous?: PayablesReport }
  | { readonly status: 'success'; readonly query: PayablesQuery; readonly report: PayablesReport }
  | { readonly status: 'error'; readonly query: PayablesQuery; readonly error: Error }

export interface PayablesStore {
  getSnapshot(): PayablesState
  subscribe(listener: () => void): () => void
  load(query: PayablesQuery): Promise<void>
  refresh(): Promise<void>
  reset(): void
}

export function createPayablesStore(gateway: PayablesGateway, session: { expireSession(): void }): PayablesStore {
  let state: PayablesState = { status: 'idle' }
  let current: PayablesQuery | undefined
  let controller: AbortController | undefined
  let revision = 0
  const listeners = new Set<() => void>()

  function publish(next: PayablesState): void {
    state = next
    listeners.forEach((listener) => listener())
  }

  function load(query: PayablesQuery, refresh: boolean): Promise<void> {
    controller?.abort()
    controller = new AbortController()
    current = query
    const ticket = ++revision
    const signal = controller.signal
    const previous = state.status === 'success' ? state.report : state.status === 'loading' ? state.previous : undefined
    publish({ status: 'loading', query, previous })

    return gateway.report(query, refresh, { signal })
      .then((report) => { if (ticket === revision) publish({ status: 'success', query, report }) })
      .catch((error: unknown) => {
        if (ticket !== revision || signal.aborted) return
        if ((error as ApiError | undefined)?.status === 401) {
          publish({ status: 'idle' })
          session.expireSession()
          return
        }
        publish({ status: 'error', query, error: error instanceof Error ? error : new Error('Payables request failed') })
      })
  }

  return {
    getSnapshot: () => state,
    subscribe(listener) {
      listeners.add(listener)
      return () => listeners.delete(listener)
    },
    load: (query) => load(query, false),
    refresh: () => current ? load(current, true) : Promise.resolve(),
    reset() {
      revision += 1
      controller?.abort()
      controller = undefined
      current = undefined
      publish({ status: 'idle' })
    },
  }
}
