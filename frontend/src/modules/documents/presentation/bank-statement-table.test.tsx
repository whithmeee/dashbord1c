import { renderToStaticMarkup } from 'react-dom/server'
import { expect, it } from 'vitest'
import type { BankRow } from '../adapters/bank-statement-gateway'
import { BankStatementTable } from './bank-statement-table'

const row: BankRow = {
  id: 1,
  date: '2026-11-30',
  number: '1',
  direction: 'incoming',
  amount_minor: 23025,
  counterparty: 'Покупатель',
  inn: '7700000001',
  purpose: 'Оплата по счёту',
  parties: [{ key: 'partner', name: 'Покупатель в 1С' }],
  status: 'ready',
}

it('keeps duplicates and manual operations out of the selected payments', () => {
  const view = renderToStaticMarkup(<BankStatementTable
    rows={[row, { ...row, id: 2, status: 'duplicate' }, { ...row, id: 3, status: 'manual' }]}
    selections={{ 1: { party: 'partner', checked: true }, 2: { party: 'partner', checked: true } }}
    disabled={false}
    onChange={() => undefined}
  />)

  expect(view).toMatch(/aria-label="Выбрать операцию 1"[^>]*checked/)
  expect(view).toMatch(/aria-label="Выбрать операцию 2"[^>]*disabled/)
  expect(view).toMatch(/aria-label="Выбрать операцию 3"[^>]*disabled/)
  expect(view).toContain('Возможный дубль')
  expect(view).toContain('Требует ручной обработки')
})

it('asks for a contract when one payment has multiple contracts', () => {
  const view = renderToStaticMarkup(<BankStatementTable
    rows={[row]}
    selections={{ 1: { party: 'partner', result: { status: 'contract', contracts: [{ key: 'one', name: 'Основной договор' }] } } }}
    disabled={false}
    onChange={() => undefined}
  />)

  expect(view).toContain('Выберите договор')
  expect(view).toContain('Договор в 1С')
  expect(view).toContain('Основной договор')
})
