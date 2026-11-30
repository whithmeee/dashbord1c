import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api'
import { automationGateway } from './automation-gateway'

type Status = { id: string; name: string }

export function OrderStatusSelect({ integrationId }: { integrationId: number }) {
  const [statuses, setStatuses] = useState<Status[]>()
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    void automationGateway.orderStatuses(integrationId, controller.signal).then(
      (result) => {
        if (!controller.signal.aborted) setStatuses(result)
      },
      (failure: unknown) => {
        if (!controller.signal.aborted) setError(failure instanceof ApiError && failure.status === 422
          ? failure.message
          : 'Не удалось загрузить статусы заказов из 1С.')
      },
    )
    return () => controller.abort()
  }, [integrationId, attempt])

  return (
    <div className="automation-status-field">
      <label>Статус заказа
        <select name="order_status" required defaultValue="">
          <option value="" disabled>{statuses?.length ? 'Выберите статус' : 'Выбор недоступен'}</option>
          {statuses?.map((status) => <option key={status.id} value={status.id}>{status.name}</option>)}
        </select>
      </label>
      {error && <>
        <p role="alert">{error}</p>
        <button type="button" onClick={() => { setError(''); setAttempt((value) => value + 1) }}>Повторить</button>
      </>}
      {!error && !statuses && <p role="status">Загружаем статусы…</p>}
      {statuses?.length === 0 && <p>В базе нет доступных статусов заказов.</p>}
    </div>
  )
}
