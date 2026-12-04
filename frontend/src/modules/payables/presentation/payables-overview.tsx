import { AlertCircle, Banknote, HandCoins, Users, Wallet } from 'lucide-react'
import type { PayablesNotice, PayablesSummary } from '../domain/payables'
import { formatDate, formatMoney } from './payables-format'

const terms = [
  { key: 'overdue', label: 'Просрочено', late: true },
  { key: 'today', label: 'К оплате на дату отчёта', late: false },
  { key: 'future', label: 'Предстоит оплатить', late: false },
  { key: 'unconfirmed', label: 'Без подтверждённого срока', late: false },
] as const

export function PayablesOverview({ summary, asOf }: { summary: PayablesSummary; asOf: string }) {
  return (
    <section className="month-close-overview payables-overview" aria-label="Сводка по кредиторке">
      <article className="payables-overview-main">
        <HandCoins size={22} aria-hidden="true" />
        <strong>{formatMoney(summary.due)}</strong>
        <span>К оплате после возможного зачёта аванса на {formatDate(asOf)}</span>
      </article>
      <article><Banknote size={22} aria-hidden="true" /><strong>{formatMoney(summary.debt)}</strong><span>Долг по данным 1С</span></article>
      <article><Wallet size={22} aria-hidden="true" /><strong>{formatMoney(summary.advance)}</strong><span>Выданный аванс</span></article>
      <article><Users size={22} aria-hidden="true" /><strong>{summary.suppliers}</strong><span>Поставщиков с долгом</span></article>
    </section>
  )
}

export function PayablesTerms({ summary, available }: { summary: PayablesSummary; available: boolean }) {
  return (
    <section className="payables-terms" aria-label="Сроки оплаты">
      <header>
        <div><h2>Сроки оплаты</h2><p>Срок берётся из документа 1С. Дата счёта или накладной срок не заменяет.</p></div>
        {!available && <small>В этой базе 1С сроки оплаты подтвердить не удалось.</small>}
      </header>
      <div className="payables-terms-grid">
        {terms.map((term) => (
          <article key={term.key} className={term.late && summary[term.key] > 0 ? 'is-late' : undefined}>
            <span>{term.label}</span>
            <strong>{formatMoney(summary[term.key])}</strong>
            <i />
          </article>
        ))}
      </div>
    </section>
  )
}

export function PayablesNotices({ notices }: { notices: readonly PayablesNotice[] }) {
  if (notices.length === 0) return null

  return (
    <ul className="payables-notices" aria-label="Ограничения данных 1С">
      {notices.map((notice) => <li key={notice.code}><AlertCircle size={18} aria-hidden="true" />{notice.message}</li>)}
    </ul>
  )
}
