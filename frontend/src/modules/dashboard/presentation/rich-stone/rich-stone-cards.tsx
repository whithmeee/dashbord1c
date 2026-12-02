import { useState } from 'react'
import { ArrowDownRight, Undo2, Building2, CalendarClock, ClipboardCheck, ShoppingCart, TrendingUp, Users, Wallet } from 'lucide-react'
import { Dialog, DialogContent } from '../../../../shared/ui/dialog'
import type { RichStoneCard, RichStoneMetric, RichStoneSnapshot } from '../../adapters/http/http-rich-stone'

const icons = {
  losses: ArrowDownRight, profit: TrendingUp, payments: CalendarClock, returns: Undo2,
  expenses: Wallet, products: ShoppingCart, employees: Users, offices: Building2, quality: ClipboardCheck,
}

const statusLabels = {
  available: 'Доступно', empty: 'Нет записей', partial: 'Неполные данные', unavailable: 'Недоступно', error: 'Ошибка источника',
}

const formatNumber = new Intl.NumberFormat('ru-RU')
const formatDate = new Intl.DateTimeFormat('ru-RU', { timeZone: 'UTC' })

function dateLabel(date: string) {
  return formatDate.format(new Date(`${date.slice(0, 10)}T00:00:00Z`))
}

function metricValue(metric: RichStoneMetric) {
  return metric.value === null ? statusLabels[metric.status] : `${formatNumber.format(metric.value)} ${metric.unit ?? ''}`.trim()
}

function exportCard(card: RichStoneCard, snapshot: RichStoneSnapshot, organizationName: string) {
  const data = { organizationName, organization: snapshot.organization, fetchedAt: snapshot.fetchedAt, period: snapshot.period, ...card }
  const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }))
  const link = document.createElement('a')
  link.href = url
  link.download = `rich-stone-${card.id}-${snapshot.period.from}.json`
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export function RichStoneCards({ snapshot, organizationName }: { snapshot: RichStoneSnapshot; organizationName: string }) {
  const [selected, setSelected] = useState<RichStoneCard>()
  const period = `${dateLabel(snapshot.period.from)} — ${dateLabel(snapshot.period.to)}`

  return (
    <>
      <div className="rich-stone-grid">
        {snapshot.cards.map((card, index) => {
          const Icon = icons[card.id]
          return (
            <article key={card.id} data-accent={card.id} className="rich-stone-card">
              <header>
                <span className="rich-stone-card-index" aria-hidden="true">{index + 1}</span>
                <div><h2>{card.title}</h2><p>{period}</p></div>
                <Icon size={20} aria-hidden="true" />
              </header>
              <dl className="rich-stone-metrics">
                {card.metrics.map((metric) => (
                  <div key={metric.metricId}>
                    <dt>{metric.label}</dt>
                    <dd data-status={metric.status}>{metricValue(metric)}</dd>
                    {metric.reason && <dd className="rich-stone-reason">{metric.reason}</dd>}
                  </div>
                ))}
              </dl>
              <button type="button" className="dashboard-refresh" onClick={() => setSelected(card)} aria-label={`Подробнее: ${card.title}`}>Подробнее</button>
            </article>
          )
        })}
      </div>
      <Dialog open={selected !== undefined} onOpenChange={(open) => { if (!open) setSelected(undefined) }}>
        {selected && (
          <DialogContent title={selected.title} description={`${organizationName} · ${period}`} size="wide">
            {selected.metrics.map((metric) => <MetricDetails key={metric.metricId} metric={metric} />)}
            <button type="button" className="dashboard-refresh" onClick={() => exportCard(selected, snapshot, organizationName)}>
              Скачать снимок JSON
            </button>
          </DialogContent>
        )}
      </Dialog>
    </>
  )
}

function MetricDetails({ metric }: { metric: RichStoneMetric }) {
  return (
    <section className="rich-stone-details">
      <h3>{metric.label}</h3>
      <p>{metricValue(metric)} · {statusLabels[metric.status]}{metric.reason && ` · ${metric.reason}`}</p>
      {metric.source && <p>Источник <code>{metric.source}</code></p>}
      {metric.rows.length > 0 && (
        <div className="rich-stone-table">
          <table>
            <thead><tr><th scope="col">Номер документа</th><th scope="col">Дата</th></tr></thead>
            <tbody>{metric.rows.map((row) => <tr key={row.id}><td>{row.number}</td><td>{dateLabel(row.date)}</td></tr>)}</tbody>
          </table>
        </div>
      )}
    </section>
  )
}
