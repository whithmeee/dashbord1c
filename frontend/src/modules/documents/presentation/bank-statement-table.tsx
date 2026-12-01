import type { BankChoice, BankRow, BankWrite } from '../adapters/bank-statement-gateway'
import { formatDocumentAmount, formatDocumentDate } from './document-status'

export type BankSelection = { checked?: boolean; party?: string; contract?: string; result?: BankWrite; error?: string }

const messages = {
  ready: 'Доступна проверка перед записью',
  manual: 'Требует ручной обработки',
  duplicate: 'Возможный дубль',
  uncertain: 'Проверьте результат записи в 1С',
  no_party: 'Контрагент по ИНН не найден в 1С',
  unsupported: 'Документ недоступен в публикации 1С',
  written: 'Записано в 1С',
  contract: 'Выберите договор',
}

function Choice({ label, options, value, disabled, onChange }: {
  label: string; options: BankChoice[]; value?: string; disabled: boolean; onChange: (value: string) => void
}) {
  return <label className="bank-statement-choice">
    {label}
    <select value={value ?? ''} disabled={disabled} onChange={(event) => onChange(event.target.value)}>
      <option value="">Выберите</option>
      {options.map((option) => <option key={option.key} value={option.key}>{option.name}{option.details && ` · ${option.details}`}</option>)}
    </select>
  </label>
}

export function BankStatementTable({ rows, selections, disabled, onChange }: {
  rows: BankRow[]; selections: Record<number, BankSelection>; disabled: boolean;
  onChange: (id: number, selection: Partial<BankSelection>) => void
}) {
  return <div className="bank-statement-table">
    <table aria-label="Операции банковской выписки">
      <thead><tr><th>Выбор</th><th>Дата и сумма</th><th>Контрагент и назначение</th><th>Статус</th></tr></thead>
      <tbody>{rows.map((row) => {
        const selection = selections[row.id] ?? {}
        const status = selection.result?.status ?? row.status
        const review = status === 'ready' || status === 'contract'
        return <tr key={row.id}>
          <td><input type="checkbox" aria-label={`Выбрать операцию ${row.id}`} checked={Boolean(selection.checked && review)}
            disabled={disabled || !review || !selection.party} onChange={(event) => onChange(row.id, { checked: event.target.checked })} /></td>
          <td>
            {formatDocumentDate(row.date)}{row.number && ` · № ${row.number}`}
            <strong>{row.direction === 'incoming' ? 'Поступление' : 'Списание'} {formatDocumentAmount(row.amount_minor / 100)} ₽</strong>
          </td>
          <td>
            <strong>{row.counterparty || 'Контрагент не указан'}</strong>
            {row.inn && <small>ИНН {row.inn}</small>}
            <div>{row.purpose}</div>
            {review && row.parties.length > 1 && <Choice label="Контрагент в 1С" value={selection.party}
              options={row.parties} disabled={disabled} onChange={(party) => onChange(row.id, { party, checked: false, contract: undefined, result: undefined, error: undefined })} />}
            {review && row.parties.length === 1 && <small>В 1С · {row.parties[0].name}</small>}
          </td>
          <td>
            {messages[status]}{selection.result?.number && ` · № ${selection.result.number}`}
            {selection.error && <small role="alert">{selection.error}</small>}
            {status === 'contract' && <Choice label="Договор в 1С" value={selection.contract} options={selection.result?.contracts ?? []}
              disabled={disabled} onChange={(contract) => onChange(row.id, { contract, checked: true })} />}
          </td>
        </tr>
      })}</tbody>
    </table>
  </div>
}
