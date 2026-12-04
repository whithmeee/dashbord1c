import { act, create, type ReactTestRenderer } from 'react-test-renderer'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { PayablesQuery } from '../domain/payables'
import { mapPayablesReport } from '../domain/payables-mapper'
import { payablesReportResponse } from '../testing/payables-fixture'
import { PayablesTable } from './payables-table'

const query: PayablesQuery = { integrationId: 7, date: '2026-11-30', search: '', sort: 'due', direction: 'desc', page: 1 }
const report = mapPayablesReport(payablesReportResponse)

describe('payables table', () => {
  let view: ReactTestRenderer | undefined

  beforeEach(() => {
    vi.useFakeTimers()
    vi.stubGlobal('window', globalThis)
  })

  afterEach(() => {
    act(() => view?.unmount())
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  function render(onQueryChange = vi.fn(), onOpen = vi.fn(), current: Partial<PayablesQuery> = {}) {
    view = create(<PayablesTable report={report} query={{ ...query, ...current }} onQueryChange={onQueryChange} onOpen={onOpen} />)
    return { onQueryChange, onOpen }
  }

  function header(label: string) {
    return view!.root.findAllByType('button').find((button) => button.children.includes(label))!
  }

  it('sorts by a new column descending and flips the direction of the active one', () => {
    const { onQueryChange } = render()

    act(() => header('Просрочено').props.onClick())
    act(() => header('К оплате').props.onClick())
    act(() => header('Поставщик').props.onClick())

    expect(onQueryChange).toHaveBeenNthCalledWith(1, { sort: 'overdue', direction: 'desc', page: 1 })
    expect(onQueryChange).toHaveBeenNthCalledWith(2, { direction: 'asc', page: 1 })
    expect(onQueryChange).toHaveBeenNthCalledWith(3, { sort: 'name', direction: 'asc', page: 1 })
  })

  it('applies the search after a pause and returns to the first page', () => {
    const { onQueryChange } = render(vi.fn(), vi.fn(), { page: 3 })

    act(() => view!.root.findByProps({ 'aria-label': 'Поиск поставщика' }).props.onChange({ target: { value: 'иван' } }))
    expect(onQueryChange).not.toHaveBeenCalled()
    act(() => { vi.advanceTimersByTime(300) })

    expect(onQueryChange).toHaveBeenCalledWith({ search: 'иван', page: 1 })
  })

  it('opens the supplier card from the name', () => {
    const { onOpen } = render()

    act(() => view!.root.findAllByProps({ className: 'payables-supplier-open' })[1].props.onClick())

    expect(onOpen).toHaveBeenCalledWith(report.items[1])
  })

  it('moves between pages only inside the available range', () => {
    view = create(<PayablesTable report={{ ...report, total: 120, page: 3 }} query={{ ...query, page: 3 }} onQueryChange={vi.fn()} onOpen={vi.fn()} />)

    expect(view.root.findAllByType('button').filter((button) => ['Назад', 'Далее'].some((label) => button.children.includes(label))).map((button) => button.props.disabled)).toEqual([false, true])
  })
})
