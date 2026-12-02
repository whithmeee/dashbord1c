import { OneCLink } from '../../shared/ui/onec-link'
import { FlaskConical, History, ListChecks, ListTodo } from 'lucide-react'
import { AutomationCard } from './automation-card'
import type { AutomationPreview, AutomationRule, AutomationRun, AutomationTask, AutomationFinding } from './automation-gateway'

const rubles = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB' })

function FindingRow({ finding, matching = true, children }: { finding: AutomationFinding; matching?: boolean; children?: React.ReactNode }) {
  return (
    <li className="automation-row">
      <div className="automation-row-content">
        <strong>{finding.counterparty}</strong>
        <p>{finding.details ?? (
          (matching ? 'Долг' : 'Долг при обнаружении') + ' старше ' + finding.age + ' дней · ' + rubles.format(finding.amount)
        )}</p>
        {!matching && <p>По последней проверке долг ниже порога правила.</p>}
        {finding.related_links?.length ? (
          <ul className="automation-list">
            {finding.related_links.map(({ label, url }, index) => (
              <li key={url ?? index}>{url ? <a href={url} target="_blank" rel="noreferrer">{label}</a> : label}</li>
            ))}
          </ul>
        ) : null}
      </div>
      <div className="automation-actions">
        {finding.open_url && <OneCLink href={finding.open_url}>Открыть в 1С</OneCLink>}
        {children}
      </div>
    </li>
  )
}

export function Preview({ preview, busy, onEnable }: {
  preview: AutomationPreview
  busy: boolean
  onEnable: () => void
}) {
  return (
    <AutomationCard title="Пробный прогон" icon={FlaskConical}>
      <p>Результатов по условию: {preview.total}. Предпросмотр показывает до 25 результатов.</p>
      {preview.starts_on && preview.closing_on && <p>Начало проверки {preview.starts_on}. Дата закрытия {preview.closing_on}.</p>}
      {preview.waiting !== undefined && preview.waiting > 0 && <p>Ожидают истечения срока: {preview.waiting}. Отсчёт начнётся после первого запуска для новых заказов.</p>}
      {!preview.complete && <p>Возраст долга рассчитан по документам за последние 12 месяцев. Более ранние остатки могут отсутствовать.</p>}
      <ul className="automation-list">{preview.items.map((finding) => <FindingRow key={finding.counterparty_key} finding={finding} />)}</ul>
      <div className="automation-actions">
        <button type="button" className="automation-primary" disabled={busy} onClick={onEnable}>Включить правило</button>
      </div>
    </AutomationCard>
  )
}

export function RuleList({ rules, busy, pending, onCheck, onPause, onRun }: {
  rules: AutomationRule[]
  busy: boolean
  pending: ReadonlySet<number>
  onRun: (id: number) => void
  onCheck: (id: number) => void
  onPause: (id: number) => void
}) {
  return (
    <AutomationCard title="Правила" icon={ListChecks}>
      {!rules.length && <p className="automation-empty">Правил пока нет.</p>}
      <ul className="automation-list">
        {rules.map((rule) => (
          <li className="automation-row" key={rule.id}>
            <div className="automation-row-content">
              <strong>{rule.integration.name} · {rule.assign_to_owner ? 'Владелец' : rule.employee?.name ?? 'Сотрудник удалён'}</strong>
              <p>{ruleCondition(rule)}</p>
              <p>{rule.weekdays ? 'По будням' : 'Каждый день'} в {rule.time} · {rule.timezone}</p>
              <p>{rule.next_run_at ? 'Следующая проверка ' + formatDate(rule.next_run_at, rule.timezone) : 'Приостановлено'}</p>
            </div>
            {rule.next_run_at
              ? <div className="automation-actions">
                  <button type="button" disabled={busy || pending.has(rule.id)} onClick={() => onRun(rule.id)}>
                    {pending.has(rule.id) ? 'Проверяем…' : 'Запустить сейчас'}
                  </button>
                  <button type="button" disabled={busy} onClick={() => onPause(rule.id)}>Приостановить</button>
                </div>
              : <button type="button" disabled={busy} onClick={() => onCheck(rule.id)}>Пробный прогон</button>}
          </li>
        ))}
      </ul>
    </AutomationCard>
  )
}

function ruleCondition(rule: AutomationRule): string {
  switch (rule.kind) {
    case 'data_quality':
      return 'Неверный ИНН контрагента'
    case 'data_quality_duplicates':
      return 'Дубли контрагентов по ИНН и КПП'
    case 'documents':
      return 'Черновик ждёт проверки больше рабочего дня или при записи в 1С возникла ошибка'
    case 'documents_duplicates':
      return 'Загружен возможный дубль'
    case 'month_close':
      return 'Критичные пункты за два рабочих дня до закрытия · закрытие ' + rule.closing_day + ' числа'
    case 'unf_orders':
      return (rule.order_status_name ?? 'Выбранный статус') + ' · без расходной накладной больше ' + rule.waiting_days + ' дн.'
    case 'receivables_unpaid':
      return 'Погашений с начала месяца нет, долг больше ' + rubles.format(rule.minimum_amount)
    default:
      return 'Долг старше ' + rule.age + ' дней и больше ' + rubles.format(rule.minimum_amount)
  }
}

const runStatus = {
  queued: 'В очереди',
  succeeded: 'Выполнено',
  failed: 'Ошибка',
  skipped: 'Пропущено',
}

function formatDate(value: string, timeZone?: string): string {
  return new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeStyle: 'short', timeZone }).format(new Date(value))
}

export function RunList({ runs, rules }: { runs: AutomationRun[]; rules: AutomationRule[] }) {
  return (
    <AutomationCard title="История запусков" icon={History}>
      {!runs.length && <p className="automation-empty">Фоновых запусков пока нет.</p>}
      <ul className="automation-list">
        {runs.map((run) => {
          const rule = rules.find(({ id }) => id === run.automation_rule_id)
          return (
            <li className="automation-row" key={run.id}>
              <div className="automation-row-content">
                <span className="automation-run-status" data-status={run.status}>{runStatus[run.status]}</span>
                {rule && <strong>{rule.integration.name}</strong>}
                {run.message && <p>{run.message}</p>}
                {run.status === 'succeeded' && <p>Совпадений {run.matches} · Новых задач {run.created_tasks}</p>}
                {run.waiting > 0 && <p>Ожидают истечения срока {run.waiting}</p>}
                {run.closed_tasks > 0 && <p>Закрыто автоматически {run.closed_tasks}</p>}
                {run.complete === false && <p>Расчёт по документам за последние 12 месяцев.</p>}
              </div>
              <time dateTime={run.scheduled_at}>{formatDate(run.scheduled_at, rule?.timezone)}</time>
            </li>
          )
        })}
      </ul>
    </AutomationCard>
  )
}

export function TaskList({ title, tasks, busy, page, onPage, onComplete }: {
  title: string
  tasks: { data: AutomationTask[]; prev_page_url: string | null; next_page_url: string | null }
  busy: boolean
  page: number
  onPage: (page: number) => void
  onComplete: (id: number) => void
}) {
  return (
    <AutomationCard title={title} icon={ListTodo}>
      {!tasks.data.length && <p className="automation-empty">Открытых задач пока нет.</p>}
      <ul className="automation-list">
        {tasks.data.map((task) => (
          <FindingRow key={task.id} finding={task} matching={task.matching}>
            <button type="button" disabled={busy} onClick={() => onComplete(task.id)}>Завершить</button>
          </FindingRow>
        ))}
      </ul>
      <div className="automation-actions">
        {tasks.prev_page_url && <button type="button" onClick={() => onPage(page - 1)}>Назад</button>}
        {tasks.next_page_url && <button type="button" onClick={() => onPage(page + 1)}>Далее</button>}
      </div>
    </AutomationCard>
  )
}
