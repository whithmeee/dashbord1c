import { ArrowDown, ArrowUp, ChevronRight, Download, Search } from 'lucide-react'
import { useEffect, useState } from 'react'
import type { PayablesQuery, PayablesReport, PayablesSortKey, PayablesSupplier } from '../domain/payables'
import { payablesExportUrl } from '../adapters/http-payables-gateway'
import { formatMoney } from './payables-format'

const columns: readonly { key: PayablesSortKey; label: string }[] = [
  { key: 'name', label: 'Поставщик' },
  { key: 'debt', label: 'Долг по 1С' },
  { key: 'advance', label: 'Аванс' },
  { key: 'due', label: 'К оплате' },
  { key: 'overdue', label: 'Просрочено' },
  { key: 'today', label: 'На дату отчёта' },
  { key: 'future', label: 'Предстоит' },
  { key: 'unconfirmed', label: 'Без срока' },
]

export function PayablesTable({ report, query, onQueryChange, onOpen }: {
  report: PayablesReport
  query: PayablesQuery
  onQueryChange: (changes: Partial<PayablesQuery>) => void
  onOpen: (supplier: PayablesSupplier) => void
}) {
  const [search, setSearch] = useState(query.search)
  const last = Math.max(1, Math.ceil(report.total / report.pageSize))

  useEffect(() => {
    if (search === query.search) return
    const timer = window.setTimeout(() => onQueryChange({ search, page: 1 }), 300)
    return () => window.clearTimeout(timer)
  }, [search, query.search, onQueryChange])

  function sortBy(key: PayablesSortKey) {
    if (query.sort === key) {
      onQueryChange({ direction: query.direction === 'asc' ? 'desc' : 'asc', page: 1 })
      return
    }
    onQueryChange({ sort: key, direction: key === 'name' ? 'asc' : 'desc', page: 1 })
  }

  return (
    <section className="payables-suppliers" data-testid="payables-table">
      <div className="payables-toolbar">
        <label className="payables-search">
          <Search size={17} aria-hidden="true" />
          <input type="search" aria-label="Поиск поставщика" placeholder="Поиск по названию поставщика" value={search} onChange={(event) => setSearch(event.target.value)} />
        </label>
        <span>{report.total === 0 ? 'Поставщиков нет' : `Найдено: ${report.total}. В файл попадут все.`}</span>
        <a className="cabinet-button" href={payablesExportUrl(query)} download><Download size={16} />Скачать Excel</a>
      </div>
      <div className="payables-table-wrap">
        <table className="payables-table">
          <thead>
            <tr>{columns.map((column) => <SortHeader key={column.key} column={column} query={query} onSort={sortBy} />)}<th aria-hidden="true" /></tr>
          </thead>
          <tbody>
            {report.items.map((supplier) => <SupplierRow key={supplier.key} supplier={supplier} onOpen={onOpen} />)}
          </tbody>
          {report.total > 0 && (
            <tfoot>
              <tr>
                <th scope="row">Итого по выборке</th>
                {(['debt', 'advance', 'due', 'overdue', 'today', 'future', 'unconfirmed'] as const).map((key) => <td key={key}>{formatMoney(report.selection[key])}</td>)}
                <td />
              </tr>
            </tfoot>
          )}
        </table>
      </div>
      {last > 1 && (
        <div className="payables-pages">
          <button type="button" className="cabinet-button" disabled={report.page <= 1} onClick={() => onQueryChange({ page: report.page - 1 })}>Назад</button>
          <span>Страница {report.page} из {last}</span>
          <button type="button" className="cabinet-button" disabled={report.page >= last} onClick={() => onQueryChange({ page: report.page + 1 })}>Далее</button>
        </div>
      )}
    </section>
  )
}

function SortHeader({ column, query, onSort }: { column: { key: PayablesSortKey; label: string }; query: PayablesQuery; onSort: (key: PayablesSortKey) => void }) {
  const active = query.sort === column.key
  const Arrow = query.direction === 'asc' ? ArrowUp : ArrowDown

  return (
    <th scope="col" aria-sort={active ? (query.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
      <button type="button" onClick={() => onSort(column.key)}>{column.label}{active && <Arrow size={14} aria-hidden="true" />}</button>
    </th>
  )
}

function SupplierRow({ supplier, onOpen }: { supplier: PayablesSupplier; onOpen: (supplier: PayablesSupplier) => void }) {
  return (
    <tr>
      <th scope="row"><button type="button" className="payables-supplier-open" aria-haspopup="dialog" onClick={() => onOpen(supplier)}>{supplier.name}</button></th>
      <td>{formatMoney(supplier.debt)}</td>
      <td>{formatMoney(supplier.advance)}</td>
      <td><strong>{formatMoney(supplier.due)}</strong></td>
      <td className={supplier.overdue > 0 ? 'is-late' : undefined}>{formatMoney(supplier.overdue)}</td>
      <td>{formatMoney(supplier.today)}</td>
      <td>{formatMoney(supplier.future)}</td>
      <td>{formatMoney(supplier.unconfirmed)}</td>
      <td aria-hidden="true"><ChevronRight size={16} /></td>
    </tr>
  )
}
