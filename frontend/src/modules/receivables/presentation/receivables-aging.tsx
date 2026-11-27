import { Download } from 'lucide-react'
import type { ReceivablesAging as Aging } from '../domain/receivables'
import { formatDate, formatMoney } from './receivables-format'

export function ReceivablesAging({ aging, exportUrl }: { aging: Aging; exportUrl: string }) {
  const largest = Math.max(1, ...aging.buckets.map((bucket) => bucket.amount))

  return (
    <section className="receivables-aging" data-testid="receivables-aging">
      <header>
        <div>
          <h2>Возраст долга</h2>
          <p>{`На ${formatDate(aging.asOf)} покупатели должны ${formatMoney(aging.total)}, должников: ${aging.debtors}.`}</p>
        </div>
        <a className="cabinet-button" href={exportUrl} download><Download size={16} />Скачать Excel</a>
      </header>
      <div className="receivables-aging-buckets">
        {aging.buckets.map((bucket, index) => (
          <article className={index >= aging.buckets.length - 2 ? 'is-late' : ''} key={bucket.key}>
            <span>{bucket.label}</span>
            <strong>{formatMoney(bucket.amount)}</strong>
            <i style={{ width: `${Math.round((bucket.amount / largest) * 100)}%` }} />
          </article>
        ))}
      </div>
      {!aging.complete && <small>{`Считаем по отгрузкам и оплатам за последние ${aging.months} мес.: более давние долги здесь не видны.`}</small>}
    </section>
  )
}
