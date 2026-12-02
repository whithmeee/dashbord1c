import { act, create, type ReactTestRenderer } from 'react-test-renderer'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const runtime = vi.hoisted(() => {
  const activeIntegration = {
    id: 1,
    name: 'Основная',
    configName: 'Бухгалтерия',
    connectedAt: null,
    isActive: true,
    status: 'active' as const,
  }
  const success = { status: 'success' as const, items: [activeIntegration], checks: {} }
  const financialState = { status: 'idle' as const }
  const listeners = new Set<() => void>()
  let state: typeof success | { status: 'loading' } = success
  let finishReload = () => undefined

  const integrationsStore = {
    subscribe(listener: () => void) {
      listeners.add(listener)
      return () => listeners.delete(listener)
    },
    getSnapshot: () => state,
    load: vi.fn(() => {
      state = { status: 'loading' as const }
      listeners.forEach((listener) => listener())
      return new Promise<void>((resolve) => {
        finishReload = () => {
          state = success
          listeners.forEach((listener) => listener())
          resolve()
        }
      })
    }),
    retry: vi.fn(),
  }
  const financialSalesStore = {
    subscribe: () => () => undefined,
    getSnapshot: () => financialState,
    setIntegration: vi.fn(),
    setMonths: vi.fn(),
    setPeriod: vi.fn(),
    setCurrency: vi.fn(),
    load: vi.fn().mockResolvedValue(undefined),
    retry: vi.fn().mockResolvedValue(undefined),
    reset: vi.fn(),
  }

  return {
    authenticatedSession: { status: 'authenticated-client' as const, session: {} },
    integrationsStore,
    financialSalesStore,
    finishReload: () => finishReload(),
    reset() {
      state = success
      finishReload = () => undefined
      integrationsStore.load.mockClear()
      financialSalesStore.setIntegration.mockClear()
      financialSalesStore.setMonths.mockClear()
      financialSalesStore.setCurrency.mockClear()
      financialSalesStore.load.mockClear()
      financialSalesStore.retry.mockClear()
      financialSalesStore.reset.mockClear()
    },
  }
})

vi.mock('../../integrations/integrations-runtime', () => ({ integrationOptionsStore: runtime.integrationsStore }))
vi.mock('../financial-sales-runtime', () => ({ financialSalesStore: runtime.financialSalesStore }))
vi.mock('../../auth/react/auth-runtime', () => ({
  authSessionStore: {
    subscribe: () => () => undefined,
    getSnapshot: () => runtime.authenticatedSession,
  },
}))
vi.mock('../../../shared/ui/select', () => ({ Select: () => null }))
vi.mock('motion/react', () => ({ motion: { div: 'div' }, useReducedMotion: () => false }))

import { FinancialSalesPage } from './financial-sales-page'

describe('FinancialSalesPage integration selection', () => {
  beforeEach(() => runtime.reset())

  it('reapplies the selected integration after its cached list is refreshed', async () => {
    let renderer!: ReactTestRenderer
    await act(async () => {
      renderer = create(<FinancialSalesPage view="overview" navigation={<span>Навигация</span>} />)
    })

    expect(runtime.financialSalesStore.setIntegration).toHaveBeenCalledTimes(1)

    await act(async () => {
      runtime.finishReload()
    })

    expect(runtime.financialSalesStore.setIntegration).toHaveBeenCalledTimes(2)
    expect(runtime.financialSalesStore.load).toHaveBeenCalledTimes(2)
    act(() => renderer.unmount())
  })

  it.each([['1 месяц', 1], ['1 год', 12]])('loads the selected period %s', async (label, months) => {
    let renderer!: ReactTestRenderer
    await act(async () => {
      renderer = create(<FinancialSalesPage view="overview" navigation={<span>Навигация</span>} />)
    })
    await act(async () => runtime.finishReload())

    const button = renderer.root.findAllByType('button').find((option) => option.children.includes(label))
    expect(button).toBeDefined()
    await act(async () => button?.props.onClick())

    expect(runtime.financialSalesStore.setMonths).toHaveBeenCalledWith(months)
    act(() => renderer.unmount())
  })
})
