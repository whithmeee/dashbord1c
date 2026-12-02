import { act, create, type ReactTestRenderer } from 'react-test-renderer'
import { afterEach, expect, it, vi } from 'vitest'
import type { RichStoneSnapshot } from '../../adapters/http/http-rich-stone'

const api = vi.hoisted(() => ({ organizations: vi.fn(), snapshot: vi.fn() }))

vi.mock('../../adapters/http/http-rich-stone', () => ({
  getRichStoneOrganizations: api.organizations,
  getRichStoneSnapshot: api.snapshot,
}))
vi.mock('../../../auth/react/auth-runtime', () => ({ authSessionStore: { expireSession: vi.fn() } }))
vi.mock('../../../../shared/ui/select', () => ({ Select: ({ ariaLabel, onValueChange }: {
  ariaLabel: string
  onValueChange: (value: string) => void
}) => <select aria-label={ariaLabel} onChange={(event) => onValueChange(event.target.value)} /> }))

import { RichStoneDashboard } from './rich-stone-dashboard'

let renderer: ReactTestRenderer
const period = { from: '2026-11-01', to: '2026-11-30' }
const fetchedAt = '2026-12-03T08:00:00Z'

afterEach(() => {
  act(() => renderer?.unmount())
  vi.resetAllMocks()
})

function pick(label: string, value: string) {
  renderer.root.findByProps({ 'aria-label': label }).props.onChange({ target: { value } })
}

function snapshot(organization: string): RichStoneSnapshot {
  return {
    organization,
    period,
    fetchedAt,
    cards: [{
      id: 'returns',
      title: 'Возвраты',
      metrics: [{
        metricId: 'returns.amount', version: 1, label: 'Суммы возвратов', source: null,
        status: 'unavailable', completeness: 'unknown', value: null, unit: null, currency: null,
        reason: 'Проверьте валюту', period, fetchedAt, rows: [],
      }],
    }],
  }
}

it('waits for explicit organization selection, refreshes the snapshot and keeps unknown money unavailable', async () => {
  api.organizations.mockResolvedValue({ organizations: { a: 'Первая организация' } })
  api.snapshot.mockResolvedValue(snapshot('a'))

  await act(async () => { renderer = create(<RichStoneDashboard integrationId={7} />) })
  expect(api.snapshot).not.toHaveBeenCalled()

  await act(async () => pick('Организация 1С', 'a'))
  const [, , month] = api.snapshot.mock.calls[0]
  expect(api.snapshot).toHaveBeenLastCalledWith(7, 'a', month, false, expect.any(AbortSignal))
  expect(renderer.root.findByProps({ 'data-status': 'unavailable' }).children.join('')).toBe('Недоступно')
  expect(renderer.root.findByProps({ className: 'rich-stone-reason' }).children.join('')).toBe('Проверьте валюту')

  const refresh = renderer.root.findAllByType('button').find((button) => button.children.includes('Обновить отчёт'))
  expect(refresh).toBeDefined()
  await act(async () => refresh?.props.onClick())
  expect(api.snapshot).toHaveBeenLastCalledWith(7, 'a', month, true, expect.any(AbortSignal))
})

it('aborts the previous organization load when the filters change and ignores its late answer', async () => {
  let completeFirst!: (snapshot: RichStoneSnapshot) => void
  api.organizations.mockResolvedValue({ organizations: { a: 'Первая', b: 'Вторая' } })
  api.snapshot
    .mockReturnValueOnce(new Promise<RichStoneSnapshot>((resolve) => { completeFirst = resolve }))
    .mockResolvedValueOnce({ ...snapshot('b'), cards: [] })
    .mockResolvedValueOnce(snapshot('b'))

  await act(async () => { renderer = create(<RichStoneDashboard integrationId={7} />) })
  await act(async () => pick('Организация 1С', 'a'))
  const previousSignal = api.snapshot.mock.calls[0][4] as AbortSignal
  await act(async () => pick('Организация 1С', 'b'))
  await act(async () => completeFirst(snapshot('a')))

  expect(previousSignal.aborted).toBe(true)
  expect(renderer.root.findAllByType('article')).toHaveLength(0)
  await act(async () => pick('Месяц отчёта', '2026-07'))
  expect(api.snapshot).toHaveBeenLastCalledWith(7, 'b', '2026-07', false, expect.any(AbortSignal))
})
