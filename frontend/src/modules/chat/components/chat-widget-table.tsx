import { OneCLink } from '../../../shared/ui/onec-link'
import { Info } from 'lucide-react'
import type { ChatWidget, ChatWidgetColumn } from '../domain/chat'
import { describeWidgetTitle, formatWidgetCell, formatWidgetColumnLabel, isNumericColumn, isVisibleWidgetColumn } from './chat-widget-format'

type ChatWidgetTableProps = {
  widget: ChatWidget
}

export function ChatWidgetTable({ widget }: ChatWidgetTableProps) {
  const { rows, totals, rowsTotal, note } = widget
  const columns = widget.columns.filter(({ key }) => isVisibleWidgetColumn(key))
  const { title, period } = describeWidgetTitle(widget.title)
  const hasTotals = columns.some(({ key }) => {
    const value = totals[key]
    return value !== null && value !== undefined
  })

  return (
    <div className="chat-widget" data-testid="chat-widget">
      <div className="chat-widget-header">
        <div className="chat-widget-heading">
          <strong>{title}</strong>
          {period && <span>{period}</span>}
        </div>
        {rowsTotal !== undefined && (
          <span className="chat-widget-count">
            Показано строк: {rows.length}{rowsTotal > rows.length && ` из ${rowsTotal}`}
          </span>
        )}
      </div>
      {rows.length === 0 && <div className="chat-widget-note">Нет строк для отображения.</div>}
      {rows.length > 0 && columns.length === 0 && <div className="chat-widget-note">1С вернула только служебные поля.</div>}
      {columns.length > 0 && (rows.length > 0 || hasTotals) && (
        <div className="chat-widget-scroll" role="region" aria-label={period ? `${title}, ${period}` : title} tabIndex={0}>
          <table>
            <thead>
              <tr>
                {columns.map((column) => (
                  <th key={column.key} scope="col" className={cellClassName(column)}>
                    {formatWidgetColumnLabel(column.label, column.key)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((row, index) => <WidgetRow key={index} columns={columns} row={row} />)}
            </tbody>
            {hasTotals && (
              <tfoot className="chat-widget-total">
                <WidgetRow columns={columns} row={totals} />
              </tfoot>
            )}
          </table>
        </div>
      )}
      {note && (
        <div className="chat-widget-note">
          <Info size={15} aria-hidden="true" />
          <span>{note}</span>
        </div>
      )}
    </div>
  )
}

function WidgetRow({ columns, row }: {
  columns: readonly ChatWidgetColumn[]
  row: Record<string, unknown>
}) {
  return (
    <tr>
      {columns.map((column) => (
        <td key={column.key} className={cellClassName(column)}>
          {column.type === 'link' ? <SourceLink value={row[column.key]} /> : formatWidgetCell(row[column.key], column.type, column.key)}
        </td>
      ))}
    </tr>
  )
}

function SourceLink({ value }: { value: unknown }) {
  if (typeof value !== 'string') return '—'
  const url = URL.canParse(value) ? new URL(value) : null
  if (!url || !['https:', 'http:'].includes(url.protocol) || url.username || url.password) return '—'
  return <OneCLink href={url.href}>Открыть в 1С</OneCLink>
}

function cellClassName(column: ChatWidgetColumn): string | undefined {
  return isNumericColumn(column.type) ? 'chat-widget-number' : undefined
}
