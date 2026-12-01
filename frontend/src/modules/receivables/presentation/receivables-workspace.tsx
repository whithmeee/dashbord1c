import { Banknote, ChevronRight, HandCoins, RefreshCw, Users } from 'lucide-react'
import { useState, type CSSProperties } from 'react'
import { MonthPicker } from '../../../shared/ui/calendar-field'
import { Select } from '../../../shared/ui/select'
import { MonthCloseChecks } from '../../month-close/presentation/month-close-checks'
import type { ReceivablesDetailsState } from '../application/receivables-store'
import type { ReceivablesSummary } from '../domain/receivables'
import { receivablesCheckExportUrl, receivablesExportUrl } from '../adapters/http-receivables-gateway'
import { ReceivablesAging } from './receivables-aging'
import { ReceivablesDebtDialog } from './receivables-debt-dialog'
import { ReceivablesDetailsDialog } from './receivables-details-dialog'
import { formatMoney, formatMonth, paidShare } from './receivables-format'

type IntegrationOption = { readonly id: number; readonly name: string }

export function ReceivablesWorkspace({ summary, integrations, integrationId, month, scanning, progress, details, onIntegrationChange, onMonthChange, onScan, onOpenCheck, onCloseDetails }: {
  summary: ReceivablesSummary
  integrations: readonly IntegrationOption[]
  integrationId: number
  month: string
  scanning: boolean
  progress: number
  details: ReceivablesDetailsState
  onIntegrationChange: (id: number) => void
  onMonthChange: (month: string) => void
  onScan: () => void
  onOpenCheck: (check: string) => void
  onCloseDetails: () => void
}) {
  const detailKey = details.status === 'success' ? details.value.check : details.status === 'idle' ? '' : details.check
  const detailTitle = summary.checks.find((check) => check.key === detailKey)?.label ?? 'Контрагенты'
  const fromSettlements = summary.basis === 'settlements'
  const [openedSnapshotId, setOpenedSnapshotId] = useState<string>()
  const snapshotId = !scanning && summary.integrationId === integrationId && summary.month === month ? summary.snapshotId : undefined

  return (
    <section className="month-close-page" data-testid="receivables-page">
      <header className="month-close-heading">
        <div>
          <span>1С · РАСЧЁТЫ С ПОКУПАТЕЛЯМИ</span>
          <h1>Контроль дебиторки</h1>
          <p>{fromSettlements ? 'Начисления, погашения и остаток долга на конец месяца.' : 'Показываем, кто не оплатил отгрузки месяца и сколько нам должны.'}</p>
        </div>
        <div className="month-close-filters">
          <label>База 1С<Select ariaLabel="База 1С" value={String(integrationId)} options={integrations.map((item) => ({ value: String(item.id), label: item.name }))} onValueChange={(value) => onIntegrationChange(Number(value))} /></label>
          <label>Месяц<MonthPicker ariaLabel="Месяц дебиторки" value={month} onValueChange={onMonthChange} /></label>
          <button className="cabinet-button cabinet-button-primary" type="button" disabled={scanning} onClick={onScan}><RefreshCw className={scanning ? 'month-close-spinner' : ''} size={17} />{scanning ? `Сканируем ${progress}%` : 'Сканировать'}</button>
        </div>
      </header>
      {scanning && <div className="month-close-progress" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress}><span style={{ width: `${progress}%` }} /></div>}
      <section className="month-close-overview receivables-overview">
        <div className="month-close-readiness" style={{ '--month-close-angle': `${paidShare(summary) * 3.6}deg` } as CSSProperties}>
          <div><strong>{paidShare(summary)}%</strong><span>{fromSettlements ? 'Погашено от начислений' : 'Оплачено от отгрузок'}</span></div>
        </div>
        {snapshotId ? (
          <article className="receivables-debt-card">
            <button type="button" className="receivables-debt-trigger" aria-haspopup="dialog" onClick={() => setOpenedSnapshotId(snapshotId)}>
              <HandCoins size={22} aria-hidden="true" />
              <strong>{formatMoney(summary.outstanding)}</strong>
              <span>Задолженность покупателей</span>
              <small>Расшифровка <ChevronRight size={14} aria-hidden="true" /></small>
            </button>
          </article>
        ) : <article><HandCoins size={22} /><strong>{formatMoney(summary.outstanding)}</strong><span>Задолженность покупателей</span></article>}
        <article><Banknote size={22} /><strong>{formatMoney(summary.shipped)}</strong><span>{fromSettlements ? 'Начислено' : 'Отгружено'} за {formatMonth(summary.month)}</span></article>
        <article><Banknote size={22} /><strong>{formatMoney(summary.paid)}</strong><span>{fromSettlements ? 'Погашено' : 'Оплачено'} за месяц</span></article>
        <article><Users size={22} /><strong>{summary.debtorsTotal}</strong><span>Должников</span></article>
      </section>
      {summary.aging && <ReceivablesAging aging={summary.aging} exportUrl={receivablesExportUrl(integrationId, month)} />}
      <MonthCloseChecks checks={summary.checks} onOpen={onOpenCheck} title="Что проверить по дебиторке" countLabel="Покупателей" />
      {snapshotId && openedSnapshotId === snapshotId && (
        <ReceivablesDebtDialog key={snapshotId} context={{ integrationId, month, snapshotId, settlements: fromSettlements }} onClose={() => setOpenedSnapshotId(undefined)} />
      )}
      <ReceivablesDetailsDialog state={details} title={detailTitle} fromSettlements={fromSettlements} buckets={summary.aging?.buckets ?? []} exportUrl={(check) => receivablesCheckExportUrl(integrationId, month, check)} onClose={onCloseDetails} />
    </section>
  )
}
