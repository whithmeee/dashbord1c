import { useState, type FormEvent } from 'react'
import type { BankAmountMode, BankColumn, BankMappingInput, BankMappingLayout } from '../adapters/bank-statement-gateway'
import { initialBankMapping } from './bank-statement-column-settings'

const fields = {
  date: 'Дата операции',
  number: 'Номер платёжного документа',
  inn: 'ИНН контрагента',
  party_account: 'Счёт контрагента',
  party_name: 'Наименование контрагента',
  purpose: 'Назначение платежа',
  own_account: 'Счёт организации',
  amount: 'Сумма',
  direction: 'Направление',
  incoming: 'Поступления',
  outgoing: 'Списания',
} satisfies Record<BankColumn, string>

const common: BankColumn[] = ['date', 'number', 'inn', 'party_account', 'party_name', 'purpose', 'own_account']
const amountFields: Record<BankAmountMode, BankColumn[]> = {
  split: ['incoming', 'outgoing'],
  direction: ['amount', 'direction'],
  signed: ['amount'],
}

export function BankStatementMapping({ layout, initial, sourceAccount, busy, onHeader, onSubmit, onReset }: {
  layout: BankMappingLayout
  initial?: BankMappingInput
  sourceAccount?: string
  busy: boolean
  onHeader: (header: number) => void
  onSubmit: (input: BankMappingInput) => void
  onReset: () => void
}) {
  const [values, setValues] = useState(() => initial ?? initialBankMapping(layout))
  const columns = [...common, ...amountFields[values.mode]]
  const required = ['date', ...amountFields[values.mode]]

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const mapping = Object.fromEntries(columns.flatMap((column) => {
      const index = values.mapping[column]
      return index === undefined ? [] : [[column, index]]
    }))
    onSubmit({ mode: values.mode, mapping, opening: String(form.get('opening') ?? ''), closing: String(form.get('closing') ?? ''),
      account: String(form.get('account') ?? '').trim() || undefined })
  }

  return <form onSubmit={submit}>
    <fieldset disabled={busy} className="bank-statement-upload">
      <h3>Сопоставление колонок</h3>
      <p>Перед записью потребуются номер операции, ИНН и счёт контрагента. Остатки возьмите из исходной выписки.</p>
      <div className="bank-statement-mapping-grid">
        <label>Строка заголовков
          <select value={layout.header} onChange={(event) => onHeader(Number(event.target.value))}>
            {layout.header_options.map(({ row, label }) => <option key={row} value={row}>{row} · {label}</option>)}
          </select>
        </label>
        <label>Как указаны суммы
          <select value={values.mode} onChange={(event) => setValues((current) => ({ ...current, mode: event.target.value as BankAmountMode }))}>
            <option value="split">Отдельно поступления и списания</option>
            <option value="direction">Сумма и колонка с направлением</option>
            <option value="signed">Поступления со знаком плюс, списания со знаком минус</option>
          </select>
        </label>
        {columns.map((field) => <label key={field}>{fields[field]}
          <select value={values.mapping[field] ?? ''} required={required.includes(field)}
            onChange={(event) => {
              const value = event.target.value
              setValues((current) => ({ ...current, mapping: { ...current.mapping, [field]: value === '' ? undefined : Number(value) } }))
            }}>
            <option value="">Не выбрано</option>
            {layout.headers.map((name, index) => <option key={index} value={index}>{index + 1} · {name}</option>)}
          </select>
        </label>)}
        {layout.recognition && <label>Расчётный счёт
          <input name="account" type="text" inputMode="numeric" pattern="[0-9]{20}" maxLength={20}
            defaultValue={initial?.account ?? sourceAccount ?? layout.account_hint ?? ''} />
        </label>}
        <label>Входящий остаток, ₽<input name="opening" defaultValue={initial?.opening} inputMode="decimal" maxLength={32} required /></label>
        <label>Исходящий остаток, ₽<input name="closing" defaultValue={initial?.closing} inputMode="decimal" maxLength={32} required /></label>
      </div>
      <div className="bank-statement-mapping-actions">
        <button className="cabinet-button" type="button" onClick={onReset}>Другая выписка</button>
        <button className="cabinet-button cabinet-button-primary" type="submit">{busy ? 'Сверяем с 1С…' : 'Показать операции'}</button>
      </div>
    </fieldset>
  </form>
}
