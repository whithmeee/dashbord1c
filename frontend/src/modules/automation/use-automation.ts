import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api'
import { automationGateway, type AutomationPreview, type AutomationWorkspace, type RuleInput } from './automation-gateway'

type LoadRequest = { page: number }
type Preview = AutomationPreview & { ruleId: number }

export function useAutomation() {
  const [request, setRequest] = useState<LoadRequest>({ page: 1 })
  const [workspace, setWorkspace] = useState<AutomationWorkspace>()
  const [preview, setPreview] = useState<Preview>()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    void automationGateway.workspace(request.page, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setWorkspace(result)
      },
      () => {
        if (!controller.signal.aborted) setError('Не удалось загрузить автоматизацию.')
      },
    )
    return () => controller.abort()
  }, [request])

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
      const rule = await automationGateway.create(input)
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

  function complete(id: number) {
    return perform(async () => {
      await automationGateway.complete(id)
      load(1)
    }, 'Не удалось завершить задачу.')
  }

  return { workspace, preview, busy, error, page: request.page, load, create, check, enable, complete }
}
