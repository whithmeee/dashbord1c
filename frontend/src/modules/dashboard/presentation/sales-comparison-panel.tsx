import type { SalesChangeDriver, SalesChangeRanking, SalesComparison, SalesReport, SalesReportPeriod } from '../domain/financial-sales'
import { useSalesComparison } from '../react/use-sales-comparison'
import './sales-comparison.css'

const date = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeZone: 'UTC' })
const money = new Intl.NumberFormat('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const signed = new Intl.NumberFormat('ru-RU', { signDisplay: 'exceptZero', maximumFractionDigits: 2 })

export function SalesComparisonPanel({ report }: { report: SalesReport }) {
  const { enabled, result } = useSalesComparison(report)
  if (!enabled) return null

  return (
    <section className="dashboard-report analytics-comparison" aria-busy={result === null}>
      <h2>Сравнение продаж</h2>
      {result === null && <p role="status">Загружаем сравнение периодов…</p>}
      {result?.data === null && <p role="status">Не удалось загрузить сравнение продаж из 1С.</p>}
      {result?.data?.status === 'empty_period' && <p>Выбранный период ещё не начался.</p>}
      {result?.data?.status === 'available' && <ComparisonResults comparison={result.data} currency={report.money.currency ?? ''} />}
    </section>
  )
}

export function ComparisonResults({ comparison, currency }: {
  comparison: Extract<SalesComparison, { status: 'available' }>; currency: string
}) {
  return (
    <>
      <dl className="analytics-comparison-totals">
        <div><dt>{periodLabel(comparison.currentPeriod)}</dt><dd>{money.format(comparison.currentAmount)} {currency}</dd></div>
        <div><dt>{periodLabel(comparison.previousPeriod)}</dt><dd>{money.format(comparison.previousAmount)} {currency}</dd></div>
        <div><dt>Изменение</dt><dd><Change value={comparison.changeAmount} currency={currency} percent={comparison.changePercent} /></dd></div>
      </dl>
      <Ranking title="Покупатели" ranks={comparison.buyers} currency={currency} />
      {comparison.productGroups ? (
        <Ranking title="Товарные группы" ranks={comparison.productGroups} currency={currency} />
      ) : <p>Разбивка по товарным группам недоступна для этих данных 1С.</p>}
    </>
  )
}

function Ranking({ title, ranks, currency }: { title: string; ranks: SalesChangeRanking; currency: string }) {
  return (
    <section className="analytics-comparison-ranking" aria-label={title}>
      <h3>{title}</h3>
      {ranks.up.length + ranks.down.length === 0 ? <p>Изменений за период нет.</p> : (
        <div className="analytics-comparison-directions">
          <Direction title="Рост" items={ranks.up} currency={currency} />
          <Direction title="Падение" items={ranks.down} currency={currency} />
        </div>
      )}
    </section>
  )
}

function Direction({ title, items, currency }: { title: string; items: readonly SalesChangeDriver[]; currency: string }) {
  return (
    <div>
      <h4>{title}</h4>
      {items.length === 0 ? <p>Нет записей.</p> : (
        <ul>
          {items.map((item) => <li key={item.key}><span>{item.name}</span><Change value={item.changeAmount} currency={currency} percent={item.changePercent} /></li>)}
        </ul>
      )}
    </div>
  )
}

function Change({ value, currency, percent }: { value: number; currency: string; percent: number | null }) {
  return <span className="analytics-comparison-change" data-direction={Math.sign(value)}>{signed.format(value)} {currency}{percent !== null && <small> ({signed.format(percent)}%)</small>}</span>
}

function periodLabel(period: SalesReportPeriod) {
  return [period.from, period.to].map((value) => date.format(new Date(`${value}T00:00:00Z`))).join(' — ')
}
