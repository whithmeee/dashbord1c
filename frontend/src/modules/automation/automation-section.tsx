import { AutomationRuleForm } from './automation-rule-form'
import { Preview, RuleList, RunList, TaskList } from './automation-lists'
import { useAutomation } from './use-automation'
import { ArrowLeft } from 'lucide-react'
import type { AutomationKind } from './automation-gateway'

export function AutomationSection({ kind, title, onBack }: { kind: AutomationKind; title: string; onBack: () => void }) {
  const isReceivables = kind === 'receivables'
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
        <TaskList title={isReceivables ? 'Задачи по дебиторке' : 'Задачи по ИНН'} tasks={workspace.tasks} busy={busy} page={page} onPage={load} onComplete={complete} />
        {workspace.can_manage && <>
          <section className="automation-card">
            <h2>{isReceivables ? 'Новое правило по дебиторке' : 'Новое правило по неверному ИНН'}</h2>
            <p>{isReceivables
              ? 'Проверьте и включите правило. Затем его можно запустить сразу из списка правил.'
              : 'Создаёт задачи по контрагентам с неверным ИНН. При исправлении закрывает задачу после следующей успешной проверки.'}</p>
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
