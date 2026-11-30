import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api'
import { automationGateway, type AutomationWorkspace } from './automation-gateway'

type Manager = { id: string; name: string }

export function OrderAssignees({ integrationId, employees }: {
  integrationId: number
  employees: AutomationWorkspace['employees']
}) {
  const [expanded, setExpanded] = useState(false)
  const [managers, setManagers] = useState<Manager[]>()
  const [error, setError] = useState('')
  const [rows, setRows] = useState<number[]>([0])

  useEffect(() => {
    if (!expanded) return
    const controller = new AbortController()
    void automationGateway.orderManagers(integrationId, controller.signal).then(
      (options) => {
        if (!controller.signal.aborted) setManagers(options)
      },
      (failure: unknown) => {
        if (!controller.signal.aborted) setError(failure instanceof ApiError && failure.status === 422
          ? failure.message
          : 'Не удалось загрузить ответственных из 1С.')
      },
    )
    return () => controller.abort()
  }, [expanded, integrationId])

  function toggle() {
    setExpanded(!expanded)
    setError('')
  }

  return (
    <div className="automation-order-assignees">
      <button type="button" aria-expanded={expanded} onClick={toggle}>
        {expanded ? 'Убрать назначения по ответственному в 1С' : 'Назначать по ответственному в 1С'}
      </button>
      {expanded && <>
        <p>Для заказов без сопоставления используется ответственный, выбранный выше.</p>
        {error && <p role="alert">{error}</p>}
        {!error && !managers && <p role="status">Загружаем ответственных…</p>}
        {managers?.length === 0 && <p>В базе нет доступных ответственных.</p>}
        {managers && managers.length > 0 && !error && <>
          {rows.map((row) => (
            <div className="automation-assignee-row" key={row}>
              <label>Ответственный за заказ в 1С
                <select name="order_manager" required defaultValue="">
                  <option value="" disabled>Выберите ответственного</option>
                  {managers.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
                </select>
              </label>
              <label>Сотрудник в кабинете
                <select name="order_employee" required defaultValue="">
                  <option value="" disabled>Выберите сотрудника</option>
                  {employees.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
                </select>
              </label>
              <button type="button" onClick={() => setRows((current) => current.filter((key) => key !== row))}>Убрать</button>
            </div>
          ))}
          <button type="button" disabled={rows.length >= Math.min(100, managers.length)} onClick={() => setRows((current) => [...current, (current.at(-1) ?? -1) + 1])}>
            Добавить сопоставление
          </button>
        </>}
      </>}
    </div>
  )
}
