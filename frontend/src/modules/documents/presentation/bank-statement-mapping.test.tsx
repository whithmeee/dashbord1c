import { renderToStaticMarkup } from 'react-dom/server'
import { afterEach, expect, it, vi } from 'vitest'
import type { BankMappingLayout } from '../adapters/bank-statement-gateway'
import { initialBankMapping, saveBankMapping } from './bank-statement-column-settings'
import { BankStatementMapping } from './bank-statement-mapping'

const layout: BankMappingLayout = {
  kind: 'mapping',
  headers: ['Дата', 'Дебет', 'Кредит'],
  header: 2,
  header_options: [{ row: 2, label: 'Дата · Дебет · Кредит' }],
  layout_key: 'columns',
  suggestions: { date: 0, outgoing: 1, incoming: 2 },
}

afterEach(() => vi.unstubAllGlobals())

it('suggests the separate credit and debit columns and asks for both balances', () => {
  const view = renderToStaticMarkup(<BankStatementMapping layout={layout} busy={false}
    onHeader={() => undefined} onSubmit={() => undefined} onReset={() => undefined} />)

  expect(view).toContain('<option value="split" selected="">')
  expect(view).toContain('Входящий остаток')
  expect(view).toContain('Исходящий остаток')
  expect(view).toContain('Строка заголовков')
  expect(initialBankMapping(layout).mapping).toEqual({ date: 0, outgoing: 1, incoming: 2 })
})

it('shows the recognized bank account for a visual statement', () => {
  const view = renderToStaticMarkup(<BankStatementMapping
    layout={{ ...layout, recognition: 'recognized', account_hint: '40702810000000000001' }}
    busy={false} onHeader={() => undefined} onSubmit={() => undefined} onReset={() => undefined}
  />)

  expect(view).toContain('Расчётный счёт')
  expect(view).toContain('value="40702810000000000001"')
})

it('remembers only the column layout and amount mode', () => {
  const storage = new Map<string, string>()
  vi.stubGlobal('localStorage', { getItem: (key: string) => storage.get(key), setItem: (key: string, value: string) => storage.set(key, value) })

  saveBankMapping(layout, { opening: '12345', closing: '67890', mode: 'signed', mapping: { date: 0, amount: 2 } })

  expect(initialBankMapping(layout)).toEqual({ mode: 'signed', mapping: { date: 0, amount: 2 } })
  expect([...storage.values()]).toEqual(['{"mode":"signed","mapping":{"date":0,"amount":2}}'])
})
