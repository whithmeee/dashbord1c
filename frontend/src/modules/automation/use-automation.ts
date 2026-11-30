import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api'
import { automationGateway, type AutomationSectionKind, type AutomationPreview, type AutomationWorkspace, type RuleInput } from './automation-gateway'

type LoadRequest = { page: number }
type Preview = AutomationPreview & { ruleId: number }

export function useAutomation(kind: AutomationSectionKind) {
  const [request, setRequest] = useState<LoadRequest>({ page: 1 })
  const [workspace, setWorkspace] = useState<AutomationWorkspace>()
  const [preview, setPreview] = useState<Preview>()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const pending = new Set(workspace?.runs.filter(({ status }) => status === 'queued').map(({ automation_rule_id }) => automation_rule_id))
  const hasPending = pending.size > 0

  useEffect(() => {
    const controller = new AbortController()
    void automationGateway.workspace(kind, request.page, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setWorkspace(result)
      },
      () => {
        if (!controller.signal.aborted) setError('Не удалось загрузить автоматизацию.')
      },
    )
    return () => controller.abort()
  }, [kind, request])

  useEffect(() => {
    if (!hasPending) return
    const timer = window.setInterval(() => setRequest(({ page }) => ({ page })), 5000)
    return () => window.clearInterval(timer)
  }, [hasPending])

  const load = (page = request.page) => {
    setError('')
    setRequest({ page })
  }

  async function perform(action: () => Promise<void>, fallback: string) {
    setBusy(true)
    setError('')
    try {
      await action()
    } catch (failure) {
      setError(failure instanceof ApiError && failure.status && [409, 422, 502].includes(failure.status)
        ? failure.message
        : fallback)
    } finally {
      setBusy(false)
    }
  }

  function create(input: RuleInput) {
    return perform(async () => {
      setPreview(undefined)
      const rule = await automationGateway.create(kind, input)
      load()
      setPreview({ ...await automationGateway.preview(rule.id), ruleId: rule.id })
    }, 'Не удалось сохранить или проверить правило.')
  }

  function check(id: number) {
    return perform(async () => {
      setPreview(undefined)
      setPreview({ ...await automationGateway.preview(id), ruleId: id })
    }, 'Не удалось выполнить пробный прогон.')
  }

  function enable(id: number, enabled: boolean) {
    return perform(async () => {
      await automationGateway.enable(id, enabled)
      setPreview(undefined)
      load()
    }, 'Не удалось изменить состояние правила.')
  }

  function run(id: number) {
    return perform(async () => {
      const run = await automationGateway.run(id)
      setWorkspace((current) => current && ({
        ...current,
        runs: [run, ...current.runs.filter(({ id }) => id !== run.id)],
      }))
      load(1)
    }, 'Не удалось запустить проверку.')
  }

  function complete(id: number) {
    return perform(async () => {
      await automationGateway.complete(id)
      load(1)
    }, 'Не удалось завершить задачу.')
  }

  return { workspace, preview, busy, error, pending, page: request.page, load, create, check, enable, run, complete }
}
