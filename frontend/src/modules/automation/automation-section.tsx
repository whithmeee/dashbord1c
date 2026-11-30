import { AutomationRuleForm } from './automation-rule-form'
import { Preview, RuleList, RunList, TaskList } from './automation-lists'
import { useAutomation } from './use-automation'
import { ArrowLeft } from 'lucide-react'
import type { AutomationSectionKind } from './automation-gateway'

const sectionCopy = {
  receivables: {
    tasks: 'Задачи по дебиторке',
    rule: 'Новое правило по дебиторке',
    description: 'Выберите, проверять возраст долга или отсутствие погашений с начала текущего месяца.',
  },
  data_quality: {
    tasks: 'Задачи по ИНН',
    rule: 'Новое правило по неверному ИНН',
    description: 'Создаёт задачи по контрагентам с неверным ИНН. При исправлении закрывает задачу после следующей успешной проверки.',
  },
  unf_orders: {
    tasks: 'Задачи по заказам УНФ',
    rule: 'Заказ без расходной накладной',
    description: 'Отсчёт начинается с первой успешной проверки, на которой заказ найден в выбранном статусе без расходной накладной.',
  },
  documents: {
    tasks: 'Задачи по документам',
    rule: 'Проверить первичку',
    description: 'Создаёт задачу, если готовый черновик ждёт проверки больше рабочего дня или запись в 1С завершилась ошибкой.',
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

  return (
    <>
      <header className="automation-header">
        <div className="automation-section-heading">
          <button type="button" onClick={onBack}><ArrowLeft size={16} aria-hidden="true" /> Все подразделы</button>
          <h1>{title}</h1>
        </div>
        <button type="button" disabled={busy} onClick={() => load()}>Обновить</button>
      </header>
      {error && <p className="automation-error" role="alert">{error}</p>}
      {busy && <p role="status">Выполняем операцию…</p>}
      {!workspace && !error && <p role="status">Загружаем правила и задачи…</p>}
      {workspace && <>
        <TaskList title={copy.tasks} tasks={workspace.tasks} busy={busy} page={page} onPage={load} onComplete={complete} />
        {workspace.can_manage && <>
          <section className="automation-card">
            <h2>{copy.rule}</h2>
            <p>{copy.description}</p>
            <AutomationRuleForm kind={kind} integrations={workspace.integrations} employees={workspace.employees} disabled={busy} onCreate={create} />
          </section>
          {preview && <Preview preview={preview} busy={busy} onEnable={() => enable(preview.ruleId, true)} />}
          <RuleList rules={workspace.rules} busy={busy} pending={pending} onCheck={check} onRun={run} onPause={(id) => enable(id, false)} />
          <RunList rules={workspace.rules} runs={workspace.runs} />
        </>}
      </>}
    </>
  )
}
