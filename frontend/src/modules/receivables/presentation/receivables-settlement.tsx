import type { BuyerSettlement } from '../domain/receivables-debt'
import { formatDate } from './receivables-format'
import './receivables-settlement.css'

const currency = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB', minimumFractionDigits: 2 })

export function ReceivablesSettlement({ settlement }: { settlement?: BuyerSettlement }) {
  if (!settlement) return <small>Данные 1С для сверки авансов недоступны.</small>

  return (
    <section className="receivables-settlement">
      <small>Взаиморасчёты на {formatDate(settlement.asOf)}</small>
      <dl className="receivables-debt-values">
        <div><dt>Долг по 1С</dt><dd>{currency.format(settlement.debt)}</dd></div>
        <div><dt>Незачтённый аванс</dt><dd>{currency.format(settlement.advance)}</dd></div>
        <div className="receivables-debt-balance"><dt>К доплате после зачёта</dt><dd>{currency.format(settlement.due)}</dd></div>
      </dl>
      {settlement.debt > 0 && settlement.due === 0 && <strong>Требуется зачёт аванса</strong>}
    </section>
  )
}
