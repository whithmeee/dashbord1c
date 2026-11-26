import { AlertCircle, LoaderCircle } from 'lucide-react'
import { Dialog, DialogContent } from '../../../shared/ui/dialog'
import type { MonthCloseDetailsState } from '../application/month-close-store'
import { UNPAID_SALES_CHECK, type MonthCloseTurnoverIssue } from '../domain/month-close'

const turnoverDescription = 'Сверка оборотов за месяц. Оплаты могут относиться к отгрузкам прошлых периодов.'
const formatAmount = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 })

export function MonthCloseDetailsDialog({ state, title, onClose }: {
  state: MonthCloseDetailsState
  title: string
  onClose: () => void
}) {
  if (state.status === 'idle') return null

  const turnover = (state.status === 'success' ? state.value.check : state.check) === UNPAID_SALES_CHECK
  const description = turnover ? turnoverDescription : 'Документы 1С, которые требуют внимания перед закрытием месяца.'

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent size="wide" title={title} description={description} testId="month-close-details">
        {state.status === 'loading' && <div className="month-close-dialog-state"><LoaderCircle className="month-close-spinner" /><span>{turnover ? 'Получаем обороты…' : 'Получаем документы…'}</span></div>}
        {state.status === 'error' && <div className="month-close-dialog-state month-close-dialog-error"><AlertCircle /><span>{state.error.message}</span></div>}
        {state.status === 'success' && state.value.items.length === 0 && <div className="month-close-dialog-state"><span>{turnover ? 'Расхождений выше порога нет.' : 'Проблемных документов нет.'}</span></div>}
        {state.status === 'success' && state.value.items.length > 0 && (
          <div className="month-close-detail-list">
            {state.value.items.map((item) => 'difference' in item ? (
              <TurnoverDetail key={JSON.stringify([item.organizationKey, item.counterpartyKey, item.currencyKey])} item={item} />
            ) : (
              <article className="month-close-detail" key={`${item.entity}-${item.refKey}`}>
                <div><strong>{item.entityLabel}</strong><span>{item.number ? `№ ${item.number}` : 'Без номера'}{item.date ? ` · ${item.date}` : ''}</span></div>
                <p>{item.message}</p>
                {item.amount !== null && <small>Сумма документа: {new Intl.NumberFormat('ru-RU').format(item.amount)}</small>}
              </article>
            ))}
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function TurnoverDetail({ item }: { item: MonthCloseTurnoverIssue }) {
  return (
    <article className="month-close-detail">
      <div><strong>{item.counterparty}</strong><span>{item.organization} · {item.currency}</span></div>
      <p>Отгружено {formatAmount.format(item.shipped)} · Оплачено {formatAmount.format(item.paid)} · Разница {formatAmount.format(item.difference)}</p>
    </article>
  )
}
