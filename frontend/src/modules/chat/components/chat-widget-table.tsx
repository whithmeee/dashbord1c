import type { ChatWidget, ChatWidgetColumn } from '../domain/chat'
import { formatWidgetCell, isNumericColumn } from './chat-widget-format'

type ChatWidgetTableProps = {
  widget: ChatWidget
}

export function ChatWidgetTable({ widget }: ChatWidgetTableProps) {
  const { title, columns, rows, totals, rowsTotal, note } = widget
  const hasTotals = columns.some(({ key }) => {
    const value = totals[key]
    return value !== null && value !== undefined
  })

  return (
    <div className="chat-widget" data-testid="chat-widget">
      <div className="chat-widget-header">
        <strong>{title}</strong>
        {rowsTotal !== undefined && (
          <span className="chat-widget-count">
            Показано строк: {rows.length}{rowsTotal > rows.length && ` из ${rowsTotal}`}
          </span>
        )}
      </div>
      {rows.length === 0 && <div className="chat-widget-note">Нет строк для отображения.</div>}
      {columns.length > 0 && (rows.length > 0 || hasTotals) && (
        <div className="chat-widget-scroll" role="region" aria-label={title} tabIndex={0}>
          <table>
            <thead>
              <tr>
                {columns.map((column) => (
                  <th key={column.key} scope="col" className={cellClassName(column)}>
                    {column.label}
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
      {note && <div className="chat-widget-note">{note}</div>}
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
          {formatWidgetCell(row[column.key], column.type)}
        </td>
      ))}
    </tr>
  )
}

function cellClassName(column: ChatWidgetColumn): string | undefined {
  return isNumericColumn(column.type) ? 'chat-widget-number' : undefined
}
