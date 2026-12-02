import { OneCLink } from '../../../shared/ui/onec-link'
import { AlertCircle, Download, ExternalLink, LoaderCircle } from 'lucide-react'
import { Dialog, DialogContent } from '../../../shared/ui/dialog'
import type { ReceivablesDetailsState } from '../application/receivables-store'
import type { ReceivablesBucket, ReceivablesIssue } from '../domain/receivables'
import { formatMoney } from './receivables-format'
import { ReceivablesSettlement } from './receivables-settlement'

export function ReceivablesDetailsDialog({ state, title, fromSettlements, buckets, exportUrl, onClose }: {
  state: ReceivablesDetailsState
  title: string
  fromSettlements: boolean
  buckets: readonly ReceivablesBucket[]
  exportUrl: (check: string) => string
  onClose: () => void
}) {
  if (state.status === 'idle') return null

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent size="wide" title={title} description="Покупатели, расчёты с которыми требуют внимания за выбранный месяц." testId="receivables-details">
        {state.status === 'loading' && <div className="month-close-dialog-state"><LoaderCircle className="month-close-spinner" /><span>Получаем покупателей…</span></div>}
        {state.status === 'error' && <div className="month-close-dialog-state month-close-dialog-error"><AlertCircle /><span>{state.error.message}</span></div>}
        {state.status === 'success' && state.value.items.length === 0 && <div className="month-close-dialog-state"><span>Замечаний по покупателям нет.</span></div>}
        {state.status === 'success' && state.value.items.length > 0 && (
          <>
            <div className="month-close-detail-toolbar">
              <span>{state.value.total > state.value.items.length ? `Показано ${state.value.items.length} из ${state.value.total}, в файл попадут все.` : `Найдено: ${state.value.total}`}</span>
              <a className="cabinet-button" href={exportUrl(state.value.check)} download><Download size={16} />Скачать Excel</a>
            </div>
            <div className="month-close-detail-list">
              {state.value.items.map((item) => (
                <CounterpartyDetail item={item} key={item.counterpartyKey} fromSettlements={fromSettlements} buckets={buckets} />
              ))}
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}

function CounterpartyDetail({ item, fromSettlements, buckets }: {
  item: ReceivablesIssue
  fromSettlements: boolean
  buckets: readonly ReceivablesBucket[]
}) {
  return (
    <article className="month-close-detail">
      <div><strong>{item.counterparty}</strong><span>{item.buckets ? 'Долг до учёта авансов' : 'По расчёту за месяц'}: {formatMoney(item.outstanding)}</span></div>
      <p>{item.message}</p>
      {item.buckets ? (
        <small>{buckets.filter((bucket) => (item.buckets?.[bucket.key] ?? 0) > 0).map((bucket) => `${bucket.label}: ${formatMoney(item.buckets?.[bucket.key] ?? 0)}`).join(' · ')}</small>
      ) : (
        <small>
          {fromSettlements ? 'Начислено' : 'Отгружено'}: {formatMoney(item.shipped)}
          {' · '}
          {fromSettlements ? 'Погашено' : 'Оплачено'}: {formatMoney(item.paid)}
        </small>
      )}
      <ReceivablesSettlement settlement={item.settlement} />
      {item.openUrl && (
        <OneCLink className="month-close-open-link" href={item.openUrl}><ExternalLink size={14} />Открыть в 1С</OneCLink>
      )}
    </article>
  )
}
