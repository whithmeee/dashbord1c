import { ArrowLeft, CircleAlert, LoaderCircle, RefreshCw, SlidersHorizontal } from 'lucide-react'
import { AutomationCard } from './automation-card'
import { AutomationRuleForm } from './automation-rule-form'
import { Preview, RuleList, RunList, TaskList } from './automation-lists'
import { useAutomation } from './use-automation'
import type { AutomationSectionKind } from './automation-gateway'

const sectionCopy = {
  receivables: {
    tasks: 'Задачи по дебиторке',
    rule: 'Новое правило по дебиторке',
    description: 'Выберите, проверять возраст долга или отсутствие погашений с начала текущего месяца.',
  },
  data_quality: {
    tasks: 'Задачи по контрагентам',
    rule: 'Новое правило контроля данных',
    description: 'Выберите проверку неверного ИНН или поиск карточек с одинаковыми ИНН и КПП.',
  },
  unf_orders: {
    tasks: 'Задачи по заказам УНФ',
    rule: 'Заказ без расходной накладной',
    description: 'Отсчёт начинается с первой успешной проверки, на которой заказ найден в выбранном статусе без расходной накладной.',
  },
  documents: {
    tasks: 'Задачи по документам',
    rule: 'Новое правило по документам',
    description: 'Выберите проверку первички или поиск загрузок с одинаковыми контрагентом, видом, номером, датой и суммой.',
  },
  month_close: {
    tasks: 'Задачи по закрытию месяца',
    rule: 'Критичные пункты перед закрытием',
    description: 'Проверяет закрываемый месяц за два рабочих дня до указанной даты. Рабочие дни — понедельник–пятница.',
  },
}

export function AutomationSection({ kind, title, onBack }: { kind: AutomationSectionKind; title: string; onBack: () => void }) {
  const copy = sectionCopy[kind]
  const { workspace, preview, busy, error, pending, page, load, create, check, enable, run, complete } = useAutomation(kind)
  const loading = !workspace && !error

  return (
    <>
      <header className="automation-header">
        <div className="automation-section-heading">
          <button type="button" className="automation-back" onClick={onBack}><ArrowLeft size={16} aria-hidden="true" /> Все подразделы</button>
          <h1 tabIndex={-1}>{title}</h1>
        </div>
        <button type="button" className="automation-button" disabled={busy || loading} onClick={() => load()}>
          <RefreshCw size={16} aria-hidden="true" />
          Обновить
        </button>
      </header>
      {error && (
        <p className="automation-callout automation-error" role="alert">
          <CircleAlert size={18} aria-hidden="true" /> {error}
        </p>
      )}
      {(busy || loading) && (
        <p className="automation-callout" role="status">
          <LoaderCircle size={18} className="automation-spinner" aria-hidden="true" />
          {loading ? 'Загружаем правила и задачи…' : 'Выполняем операцию…'}
        </p>
      )}
      {workspace && <>
        <TaskList title={copy.tasks} tasks={workspace.tasks} busy={busy} page={page} onPage={load} onComplete={complete} />
        {workspace.can_manage && <>
          <AutomationCard title={copy.rule} icon={SlidersHorizontal}>
            <p className="automation-rule-description">{copy.description}</p>
            <AutomationRuleForm kind={kind} integrations={workspace.integrations} employees={workspace.employees} disabled={busy} onCreate={create} />
          </AutomationCard>
          {preview && <Preview preview={preview} busy={busy} onEnable={() => enable(preview.ruleId, true)} />}
          <div className="automation-activity">
            <RuleList rules={workspace.rules} busy={busy} pending={pending} onCheck={check} onRun={run} onPause={(id) => enable(id, false)} />
            <RunList rules={workspace.rules} runs={workspace.runs} />
          </div>
        </>}
      </>}
    </>
  )
}
