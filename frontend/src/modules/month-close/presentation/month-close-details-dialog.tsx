import { OneCLink } from '../../../shared/ui/onec-link'
import { AlertCircle, Download, ExternalLink, LoaderCircle } from 'lucide-react'
import { Dialog, DialogContent } from '../../../shared/ui/dialog'
import type { MonthCloseDetailsState } from '../application/month-close-store'
import { BALANCE_CHECKS, UNPAID_SALES_CHECK, type MonthCloseDocumentIssue, type MonthCloseTurnoverIssue } from '../domain/month-close'

const turnoverDescription = 'Сверка оборотов за месяц. Оплаты могут относиться к отгрузкам прошлых периодов.'
const formatAmount = new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 })

export function MonthCloseDetailsDialog({ state, title, exportUrl, onClose }: {
  state: MonthCloseDetailsState
  title: string
  exportUrl: (check: string) => string
  onClose: () => void
}) {
  if (state.status === 'idle') return null

  const check = state.status === 'success' ? state.value.check : state.check
  const turnover = check === UNPAID_SALES_CHECK
  const balances = BALANCE_CHECKS.includes(check)
  const description = turnover ? turnoverDescription : balances
    ? 'Остатки по данным 1С на конец выбранного месяца.'
    : 'Документы 1С, которые требуют внимания перед закрытием месяца.'

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent size="wide" title={title} description={description} testId="month-close-details">
        {state.status === 'loading' && <div className="month-close-dialog-state"><LoaderCircle className="month-close-spinner" /><span>{turnover ? 'Получаем обороты…' : balances ? 'Получаем остатки…' : 'Получаем документы…'}</span></div>}
        {state.status === 'error' && <div className="month-close-dialog-state month-close-dialog-error"><AlertCircle /><span>{state.error.message}</span></div>}
        {state.status === 'success' && state.value.items.length === 0 && <div className="month-close-dialog-state"><span>{turnover ? 'Расхождений выше порога нет.' : balances ? 'Замечаний по остаткам нет.' : 'Проблемных документов нет.'}</span></div>}
        {state.status === 'success' && state.value.items.length > 0 && (
          <>
            <div className="month-close-detail-toolbar">
              <span>{state.value.total > state.value.items.length ? `Показано ${state.value.items.length} из ${state.value.total}, в файл попадут все.` : `Найдено: ${state.value.total}`}</span>
              <a className="cabinet-button" href={exportUrl(state.value.check)} download><Download size={16} />Скачать Excel</a>
            </div>
            <div className="month-close-detail-list">
              {state.value.items.map((item) => 'difference' in item ? (
                <TurnoverDetail key={JSON.stringify([item.organizationKey, item.counterpartyKey, item.currencyKey])} item={item} />
              ) : (
                <DocumentDetail key={`${item.entity}-${item.refKey}`} item={item} balances={balances} />
              ))}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}

function DocumentDetail({ item, balances }: { item: MonthCloseDocumentIssue; balances: boolean }) {
  return (
    <article className="month-close-detail">
      <div><strong>{item.entityLabel}</strong><span>{item.number ? `№ ${item.number}` : balances ? '' : 'Без номера'}{item.date ? `${balances ? '' : ' · '}${item.date}` : ''}</span></div>
      <p>{item.message}</p>
      {item.amount !== null && <small>{balances ? 'Сальдо' : 'Сумма документа'}: {formatAmount.format(item.amount)}</small>}
      {item.openUrl !== null && (
        <OneCLink className="month-close-open-link" href={item.openUrl}><ExternalLink size={14} />Открыть в 1С</OneCLink>
      )}
    </article>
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
