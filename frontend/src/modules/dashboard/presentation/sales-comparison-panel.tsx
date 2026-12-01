import { useState } from 'react'
import type { SalesChangeDriver, SalesChangeRanking, SalesComparison, SalesProductGrouping, SalesReport, SalesReportPeriod } from '../domain/financial-sales'
import { useSalesComparison, useSalesComparisonProducts } from '../react/use-sales-comparison'
import './sales-comparison.css'

const date = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeZone: 'UTC' })
const money = new Intl.NumberFormat('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const signed = new Intl.NumberFormat('ru-RU', { signDisplay: 'exceptZero', maximumFractionDigits: 2 })

export function SalesComparisonPanel({ report }: { report: SalesReport }) {
  const { enabled, result, retry } = useSalesComparison(report)
  if (!enabled) return null
  const comparison = result?.status === 'success' ? result.data : null

  return (
    <section className="dashboard-report analytics-comparison" aria-busy={result === null}>
      <h2>Сравнение продаж</h2>
      {result === null && <p role="status">Загружаем сравнение периодов…</p>}
      {result?.status === 'error' && <ComparisonError message="Не удалось загрузить сравнение продаж из 1С." retry={retry} />}
      {comparison?.status === 'empty_period' && <p>Выбранный период ещё не начался.</p>}
      {comparison?.status === 'available' && (
        <>
          <ComparisonResults comparison={comparison} currency={report.money.currency ?? ''} />
          {comparison.productGroups === null && <ComparisonProducts report={report} />}
        </>
      )}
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
      ) : null}
    </>
  )
}

function ComparisonProducts({ report }: { report: SalesReport }) {
  const [grouping, setGrouping] = useState<SalesProductGrouping>('group')
  const { result, retry } = useSalesComparisonProducts(report, grouping)
  const ranks = result?.status === 'success' ? result.data : null
  const coverage = ranks?.coveragePercent

  return (
    <section className="analytics-comparison-ranking" aria-busy={result === null}>
      <h3>Продажи по товарам</h3>
      <div className="analytics-comparison-grouping" role="group" aria-label="Группировка продаж по товарам">
        <button className="dashboard-refresh" type="button" aria-pressed={grouping === 'group'} onClick={() => setGrouping('group')}>По товарным группам</button>
        <button className="dashboard-refresh" type="button" aria-pressed={grouping === 'product'} onClick={() => setGrouping('product')}>По номенклатуре</button>
      </div>
      {result === null && <p role="status">Загружаем разбивку продаж…</p>}
      {result?.status === 'error' && <ComparisonError message="Не удалось загрузить разбивку продаж из 1С." retry={retry} />}
      {result?.status === 'success' && ranks === null && <p>Разбивка продаж по товарам недоступна для этих данных 1С.</p>}
      {ranks && <Ranking ranks={ranks} currency={report.money.currency ?? ''} />}
      {coverage !== undefined && coverage < 100 && (
        <div className="analytics-comparison-error">
          <p role="status">Группировка проверена для {coverage}% суммы продаж за оба периода. Остальные товары показаны отдельно.</p>
          <button className="dashboard-refresh" type="button" onClick={retry}>Уточнить</button>
        </div>
      )}
    </section>
  )
}

function ComparisonError({ message, retry }: { message: string; retry: () => void }) {
  return <div className="analytics-comparison-error"><p role="status">{message}</p><button className="dashboard-refresh" type="button" onClick={retry}>Повторить</button></div>
}

function Ranking({ title, ranks, currency }: { title?: string; ranks: SalesChangeRanking; currency: string }) {
  return (
    <section className="analytics-comparison-ranking" aria-label={title}>
      {title && <h3>{title}</h3>}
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
