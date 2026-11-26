import { Info } from 'lucide-react'
import type { ChatWidget, ChatWidgetColumn } from '../domain/chat'
import { describeWidgetTitle, formatWidgetCell, formatWidgetColumnLabel, isNumericColumn, isOneCIdentifier } from './chat-widget-format'

type ChatWidgetTableProps = {
  widget: ChatWidget
}

export function ChatWidgetTable({ widget }: ChatWidgetTableProps) {
  const { columns, rows, totals, rowsTotal, note } = widget
  const { title, period } = describeWidgetTitle(widget.title)
  const hasTotals = columns.some(({ key }) => {
    const value = totals[key]
    return value !== null && value !== undefined
  })

  return (
    <div className="chat-widget" data-testid="chat-widget">
      <div className="chat-widget-header">
        <div className="chat-widget-heading">
          <strong title={widget.title}>{title}</strong>
          {period && <span>{period}</span>}
        </div>
        {rowsTotal !== undefined && (
          <span className="chat-widget-count">
            Показано строк: {rows.length}{rowsTotal > rows.length && ` из ${rowsTotal}`}
          </span>
        )}
      </div>
      {rows.length === 0 && <div className="chat-widget-note">Нет строк для отображения.</div>}
      {columns.length > 0 && (rows.length > 0 || hasTotals) && (
        <div className="chat-widget-scroll" role="region" aria-label={period ? `${title}, ${period}` : title} tabIndex={0}>
          <table>
            <thead>
              <tr>
                {columns.map((column) => (
                  <th key={column.key} scope="col" className={cellClassName(column)}>
                    {formatWidgetColumnLabel(column.label)}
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
          <WidgetCellValue value={row[column.key]} type={column.type} />
        </td>
      ))}
    </tr>
  )
}

function WidgetCellValue({ value, type }: { value: unknown; type: ChatWidgetColumn['type'] }) {
  if (!isNumericColumn(type) && isOneCIdentifier(value)) {
    return (
      <details className="chat-widget-id">
        <summary>ID 1С <code>{`${value.slice(0, 8)}…`}</code></summary>
        <code>{value}</code>
      </details>
    )
  }

  return formatWidgetCell(value, type)
}

function cellClassName(column: ChatWidgetColumn): string | undefined {
  return isNumericColumn(column.type) ? 'chat-widget-number' : undefined
}
