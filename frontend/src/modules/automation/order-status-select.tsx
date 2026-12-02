import { useEffect, useState } from 'react'
import { ApiError } from '../../shared/api'
import { automationGateway } from './automation-gateway'
import { AutomationSelect } from './automation-select'

type Status = { id: string; name: string }

export function OrderStatusSelect({ integrationId, value, onValueChange, disabled }: {
  integrationId: number
  value: string
  onValueChange: (value: string) => void
  disabled: boolean
}) {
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
      <AutomationSelect
        label="Статус заказа"
        name="order_status"
        value={value}
        onValueChange={onValueChange}
        options={statuses?.map(({ id, name }) => ({ value: id, label: name })) ?? []}
        placeholder={statuses?.length ? 'Выберите статус' : 'Выбор недоступен'}
        disabled={disabled || !statuses?.length}
        required
      />
      {error && <>
        <p role="alert">{error}</p>
        <button type="button" onClick={() => { setError(''); setAttempt((value) => value + 1) }}>Повторить</button>
      </>}
      {!error && !statuses && <p role="status">Загружаем статусы…</p>}
      {statuses?.length === 0 && <p>В базе нет доступных статусов заказов.</p>}
    </div>
  )
}
