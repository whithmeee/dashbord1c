import { Select } from '../../../shared/ui/select'
import type { DocumentReconciliation, ReconciliationSide } from '../domain/document-reconciliation'
import { Field } from './document-editor-fields'
import { formatDocumentAmount, formatDocumentDate } from './document-status'

export function ReconciliationSideField({ act, onChange }: {
  act: DocumentReconciliation
  onChange: (side: ReconciliationSide) => void
}) {
  const options = [
    { value: 'sender', label: act.sender ? `Отправитель — ${act.sender}` : 'Отправитель' },
    { value: 'recipient', label: act.recipient ? `Получатель — ${act.recipient}` : 'Получатель' },
  ]
  return (
    <Field label="Наша сторона в акте">
      <Select ariaLabel="Наша сторона в акте" value={act.side ?? ''} options={options} placeholder="Выберите сторону"
        onValueChange={(side) => { if (side === 'recipient' || side === 'sender') onChange(side) }} />
    </Field>
  )
}

export function ReconciliationPreview({ act }: { act: DocumentReconciliation }) {
  const totals = [
    ['Сальдо на начало', act.openingDebit, act.openingCredit],
    ['Обороты', act.turnoverDebit, act.turnoverCredit],
    ['Сальдо на конец', act.closingDebit, act.closingCredit],
  ] as const

  return (
    <section className="document-reconciliation">
      <p>Период {formatDocumentDate(act.from)} — {formatDocumentDate(act.to)} · Валюта {act.currency || '—'}</p>
      <div className="document-preview-table">
        <table className="document-reconciliation-table">
          <caption>Сводка по данным отправителя</caption>
          <thead><tr><th scope="col">Показатель</th><th scope="col">Дебет</th><th scope="col">Кредит</th></tr></thead>
          <tbody>{totals.map(([title, debit, credit]) => (
            <tr key={title}><th scope="row">{title}</th><td>{formatDocumentAmount(debit)}</td><td>{formatDocumentAmount(credit)}</td></tr>
          ))}</tbody>
        </table>
      </div>
      {act.rows.length > 0 && (
        <div className="document-preview-table">
          <table className="document-reconciliation-table">
            <caption>Операции акта сверки</caption>
            <thead><tr><th scope="col">Дата</th><th scope="col">Документ и операция</th><th scope="col">Дебет</th><th scope="col">Кредит</th></tr></thead>
            <tbody>{act.rows.map((row, index) => (
              <tr key={index}>
                <td>{formatDocumentDate(row.date)}</td>
                <td>{[row.documentName, row.documentNumber, row.documentDate && formatDocumentDate(row.documentDate), row.description, row.contract].filter(Boolean).join(' · ') || '—'}</td>
                <td>{formatDocumentAmount(row.debit)}</td><td>{formatDocumentAmount(row.credit)}</td>
              </tr>
            ))}</tbody>
          </table>
        </div>
      )}
    </section>
  )
}
