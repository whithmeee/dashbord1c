import { AutomationRuleForm } from './automation-rule-form'
import { Preview, RuleList, RunList, TaskList } from './automation-lists'
import { useAutomation } from './use-automation'
import './automation.css'

export function AutomationPage() {
  const { workspace, preview, busy, error, page, load, create, check, enable, complete } = useAutomation()

  return (
    <div className="automation-page">
      <header className="automation-header">
        <h1>Автоматизация</h1>
        <button type="button" disabled={busy} onClick={() => load()}>Обновить</button>
      </header>
      {error && <p className="automation-error" role="alert">{error}</p>}
      {busy && <p role="status">Выполняем операцию…</p>}
      {!workspace && !error && <p role="status">Загружаем автоматизацию…</p>}
      {workspace && <>
        <TaskList tasks={workspace.tasks} busy={busy} page={page} onPage={load} onComplete={complete} />
        {workspace.can_manage && <>
          <section className="automation-card">
            <h2>Новое правило по дебиторке</h2>
            <AutomationRuleForm integrations={workspace.integrations} employees={workspace.employees} disabled={busy} onCreate={create} />
          </section>
          {preview && <Preview preview={preview} busy={busy} onEnable={() => enable(preview.ruleId, true)} />}
          <RuleList rules={workspace.rules} busy={busy} onCheck={check} onPause={(id) => enable(id, false)} />
          <RunList rules={workspace.rules} runs={workspace.runs} />
        </>}
      </>}
    </div>
  )
}
