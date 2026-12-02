import { OneCLink } from '../../../shared/ui/onec-link'
import { useCallback, useEffect, useState } from 'react'
import { ArrowLeft, ChevronRight } from 'lucide-react'
import { describeError } from '../../../shared/api'
import { Dialog, DialogContent } from '../../../shared/ui/dialog'
import { receivablesDebtGateway } from '../adapters/http-receivables-gateway'
import type { DebtPage, DebtPosition } from '../domain/receivables-debt'
import { formatDate, formatMonth } from './receivables-format'
import { ReceivablesSettlement } from './receivables-settlement'

type DebtContext = { integrationId: number; month: string; snapshotId: string; settlements: boolean }
type Load<T> = (signal: AbortSignal) => Promise<T>
type Result<T> = { value: T; error?: never } | { error: string; value?: never }

const money = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB', minimumFractionDigits: 2 })

function useDebtData<T>(load: Load<T>) {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<{ load: Load<T>; attempt: number; result: Result<T> }>()

  useEffect(() => {
    const controller = new AbortController()
    void load(controller.signal).then(
      (value) => { if (!controller.signal.aborted) setResult({ load, attempt, result: { value } }) },
      (error: unknown) => { if (!controller.signal.aborted) setResult({ load, attempt, result: { error: describeError(error) } }) },
    )

    return () => controller.abort()
  }, [load, attempt])

  return {
    result: result?.load === load && result.attempt === attempt ? result.result : undefined,
    retry: () => setAttempt((current) => current + 1),
  }
}

export function ReceivablesDebtDialog({ context, onClose }: { context: DebtContext; onClose: () => void }) {
  const [buyer, setBuyer] = useState<DebtPosition>()
  const [page, setPage] = useState(1)

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent title="Из чего сложилась задолженность" size="wide" testId="receivables-debt-dialog"
        description={context.settlements
          ? `Остатки за ${formatMonth(context.month)}. В сумму входят положительные остатки по покупателям и организациям.`
          : `Расчёт за ${formatMonth(context.month)} по отгрузкам и оплатам этого месяца. Остатки прошлых периодов в карточку не входят.`}>
        {buyer ? <>
          <button type="button" className="cabinet-button receivables-debt-back" onClick={() => setBuyer(undefined)}><ArrowLeft size={16} aria-hidden="true" /> К списку покупателей</button>
          <BuyerDebt context={context} buyer={buyer} />
        </> : <DebtBuyers context={context} page={page} onPage={setPage} onBuyer={setBuyer} />}
      </DialogContent>
    </Dialog>
  )
}

function DebtBuyers({ context, page, onPage, onBuyer }: {
  context: DebtContext; page: number; onPage: (page: number) => void; onBuyer: (buyer: DebtPosition) => void
}) {
  const { integrationId, month, snapshotId } = context
  const load = useCallback((signal: AbortSignal) => receivablesDebtGateway.positions(integrationId, month, snapshotId, page, signal), [integrationId, month, snapshotId, page])
  const { result, retry } = useDebtData(load)
  if (!result) return <p role="status">Загружаем покупателей…</p>
  if (result.error !== undefined) return <DebtError error={result.error} retry={retry} />

  const debt = result.value
  return <>
    <div className="receivables-debt-heading"><strong>{money.format(debt.outstanding)}</strong><span>Покупателей с долгом: {debt.total}</span></div>
    {debt.items.length === 0 && <p>Покупателей с положительным остатком нет.</p>}
    <ul className="receivables-debt-list">
      {debt.items.map((row) => (
        <li key={row.key}>
          <button type="button" className="receivables-debt-buyer" onClick={() => onBuyer(row)}>
            <span><strong>{row.name}</strong><small>{row.reason}</small></span>
            <strong>{money.format(row.outstanding)}</strong><ChevronRight size={16} aria-hidden="true" />
          </button>
        </li>
      ))}
    </ul>
    <DebtPagination data={debt} onPage={onPage} />
  </>
}

function BuyerDebt({ context, buyer }: { context: DebtContext; buyer: DebtPosition }) {
  const [page, setPage] = useState(1)
  const { integrationId, month, snapshotId, settlements } = context
  const load = useCallback((signal: AbortSignal) => receivablesDebtGateway.documents(integrationId, month, snapshotId, buyer.key, page, signal), [integrationId, month, snapshotId, buyer.key, page])
  const { result, retry } = useDebtData(load)
  const data = result?.value

  return <>
    <div className="receivables-debt-heading"><h3>{buyer.name}</h3>{buyer.openUrl && <OneCLink className="cabinet-button" href={buyer.openUrl}>Покупатель в 1С</OneCLink>}</div>
    <dl className="receivables-debt-values">
      {buyer.opening !== null && <div><dt>Расчётное сальдо на начало месяца</dt><dd>{money.format(buyer.opening)}</dd></div>}
      <div><dt>{settlements ? 'Начислено' : 'Отгружено'} за месяц</dt><dd>{money.format(buyer.shipped)}</dd></div>
      <div><dt>{settlements ? 'Погашено' : 'Оплачено'} за месяц</dt><dd>{money.format(buyer.paid)}</dd></div>
      {buyer.excludedNegative > 0 && <div><dt>Исключённые отрицательные остатки</dt><dd>+ {money.format(buyer.excludedNegative)}</dd></div>}
      <div className="receivables-debt-balance"><dt>Остаток задолженности</dt><dd>{money.format(buyer.outstanding)}</dd></div>
    </dl>
    <p>{buyer.reason}</p>
    <ReceivablesSettlement settlement={buyer.settlement} />
    <h3>{settlements ? 'Движения за выбранный месяц' : 'Отгрузки и оплаты за выбранный месяц'}</h3>
    {!result && <p role="status">Загружаем движения…</p>}
    {result?.error !== undefined && <DebtError error={result.error} retry={retry} />}
    {data?.state === 'changed' && <p>Текущие движения в 1С отличаются от сохранённой расшифровки. Обновите отчёт.</p>}
    {data?.state === 'unavailable' && <p>Публикация 1С не предоставила движения по этому покупателю.</p>}
    {data?.state === 'available' && (data.items.length > 0 ? <>
      <ul className="receivables-debt-list">
        {data.items.map((row, index) => (
          <li key={index} className="receivables-debt-document">
            <span><strong>{row.direction === 'shipped' ? (settlements ? 'Начисление' : 'Отгрузка') : (settlements ? 'Погашение' : 'Оплата')}{row.number && ` № ${row.number}`}</strong>
              <small>{row.date ? formatDate(row.date) : ''}</small></span>
            <strong>{money.format(row.amount)}</strong>
            {row.openUrl && <OneCLink href={row.openUrl}>Открыть в 1С</OneCLink>}
          </li>
        ))}
      </ul>
      <DebtPagination data={data} onPage={setPage} />
    </> : <p>{settlements && buyer.opening !== null && buyer.opening > 0
      ? 'Движений за месяц нет. Остаток перенесён с начала месяца. Исходные документы за прошлые периоды здесь не показаны.'
      : 'За выбранный месяц движений нет.'}</p>)}
  </>
}

function DebtPagination({ data, onPage }: { data: DebtPage<unknown>; onPage: (page: number) => void }) {
  const last = Math.ceil(data.total / data.pageSize)
  if (last <= 1) return null

  return <div className="receivables-debt-pages">
    <button type="button" className="cabinet-button" disabled={data.page <= 1} onClick={() => onPage(data.page - 1)}>Назад</button>
    <span>Страница {data.page} из {last}</span>
    <button type="button" className="cabinet-button" disabled={data.page >= last} onClick={() => onPage(data.page + 1)}>Далее</button>
  </div>
}

function DebtError({ error, retry }: { error: string; retry: () => void }) {
  return <div className="receivables-debt-error" role="alert">
    <p>{error}</p><button className="cabinet-button" type="button" onClick={retry}>Повторить</button>
  </div>
}
