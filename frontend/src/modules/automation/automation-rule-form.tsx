import { useId, useState, type FormEvent } from 'react'
import type { AutomationKind, AutomationSectionKind, AutomationWorkspace, RuleInput } from './automation-gateway'

import { AutomationSelect } from './automation-select'
import { OrderAssignees } from './order-assignees'
import { OrderStatusSelect } from './order-status-select'

type Props = Pick<AutomationWorkspace, 'integrations' | 'employees'> & {
  kind?: AutomationSectionKind
  disabled: boolean
  onCreate: (input: RuleInput) => void
}

const conditions: Partial<Record<AutomationSectionKind, { primary: string; alternate: string; kind: AutomationKind }>> = {
  receivables: {
    primary: 'Долг старше выбранного срока',
    alternate: 'Нет погашений с начала месяца',
    kind: 'receivables_unpaid',
  },
  data_quality: {
    primary: 'Неверный ИНН контрагента',
    alternate: 'Разобрать дубли контрагентов',
    kind: 'data_quality_duplicates',
  },
  documents: {
    primary: 'Первичка ждёт проверки или не записалась в 1С',
    alternate: 'Загружен возможный дубль',
    kind: 'documents_duplicates',
  },
}

export function AutomationRuleForm({ integrations, employees, kind = 'receivables', disabled, onCreate }: Props) {
  const formId = useId()
  const [alternate, setAlternate] = useState(false)
  const [selectedIntegration, setSelectedIntegration] = useState<number>()
  const [selectedOrderStatus, setSelectedOrderStatus] = useState<{ integrationId: number; value: string }>()
  const integrationId = integrations.find(({ id }) => id === selectedIntegration)?.id ?? integrations[0]?.id
  const choices = conditions[kind]
  const ruleKind = alternate && choices ? choices.kind : kind
  const orderStatus = selectedOrderStatus && selectedOrderStatus.integrationId === integrationId
    ? selectedOrderStatus.value
    : ''

  if (integrationId === undefined) {
    return <p className="automation-empty">Подключите базу 1С, чтобы создать правило.</p>
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (disabled || (kind === 'unf_orders' && !orderStatus)) return

    const values = new FormData(event.currentTarget)
    onCreate({
      kind: ruleKind,
      integration_id: Number(values.get('integration')),
      employee_id: values.get('employee') === 'owner' ? null : Number(values.get('employee')),
      ...(kind === 'receivables' && { minimum_amount: Number(values.get('amount')) }),
      ...(ruleKind === 'receivables' && { age: Number(values.get('age')) }),
      ...(kind === 'unf_orders' && {
        order_status_key: orderStatus,
        waiting_days: Number(values.get('waiting_days')),
        order_assignees: values.getAll('order_manager').map((key, index) => ({
          manager_key: String(key),
          employee_id: Number(values.getAll('order_employee')[index]),
        })),
      }),
      ...(kind === 'month_close' && { closing_day: Number(values.get('closing_day')) }),
      time: String(values.get('time')),
      timezone: String(values.get('timezone')).trim(),
      weekdays: values.get('frequency') === 'weekdays',
    })
  }

  return (
    <form onSubmit={submit}>
      <fieldset disabled={disabled} className="automation-form">
        <div className="automation-form-group" role="group" aria-labelledby={`${formId}-conditions`}>
          <h3 id={`${formId}-conditions`}>Параметры правила</h3>
          <div className="automation-fields">
            <AutomationSelect
              label="База 1С"
              name="integration"
              value={String(integrationId)}
              options={integrations.map(({ id, name }) => ({ value: String(id), label: name }))}
              onValueChange={(value) => {
                setSelectedIntegration(Number(value))
                setSelectedOrderStatus(undefined)
              }}
              disabled={disabled}
            />
            <AutomationSelect
              label="Ответственный"
              name="employee"
              defaultValue="owner"
              options={[
                { value: 'owner', label: 'Назначить себе' },
                ...employees.map(({ id, name }) => ({ value: String(id), label: name })),
              ]}
              disabled={disabled}
            />
            {choices && (
              <AutomationSelect
                label="Условие"
                name="condition"
                value={alternate ? 'alternate' : 'primary'}
                options={[
                  { value: 'primary', label: choices.primary },
                  { value: 'alternate', label: choices.alternate },
                ]}
                onValueChange={(value) => setAlternate(value === 'alternate')}
                disabled={disabled}
              />
            )}
            {ruleKind === 'receivables' && (
              <AutomationSelect
                label="Возраст долга"
                name="age"
                defaultValue="30"
                options={[30, 60, 90].map((age) => ({ value: String(age), label: `Свыше ${age} дней` }))}
                disabled={disabled}
              />
            )}
            {kind === 'receivables' && (
              <label>{ruleKind === 'receivables_unpaid' ? 'Общий долг больше, ₽' : 'Сумма такого долга больше, ₽'}
                <input name="amount" type="number" required min="0" step="0.01" defaultValue={100_000} />
              </label>
            )}
            {kind === 'unf_orders' && <>
              <OrderStatusSelect
                key={integrationId}
                integrationId={integrationId}
                value={orderStatus}
                onValueChange={(value) => setSelectedOrderStatus({ integrationId, value })}
                disabled={disabled}
              />
              <label>Без накладной больше, дней
                <input name="waiting_days" type="number" required min="1" max="365" step="1" defaultValue={2} />
              </label>
            </>}
            {kind === 'month_close' && (
              <label>День закрытия в следующем месяце
                <input name="closing_day" type="number" required min="1" max="31" step="1" defaultValue={5} />
              </label>
            )}
          </div>
          {kind === 'unf_orders' && employees.length > 0 && (
            <OrderAssignees key={integrationId} integrationId={integrationId} employees={employees} disabled={disabled} />
          )}
        </div>
        <div className="automation-form-group" role="group" aria-labelledby={`${formId}-schedule`}>
          <h3 id={`${formId}-schedule`}>Расписание</h3>
          <div className="automation-fields">
            <AutomationSelect
              label="Дни проверки"
              name="frequency"
              defaultValue="weekdays"
              options={[
                { value: 'weekdays', label: 'По будням' },
                { value: 'daily', label: 'Каждый день' },
              ]}
              disabled={disabled}
            />
            <label>Время проверки
              <input name="time" type="time" required defaultValue="09:00" />
            </label>
            <label>Часовой пояс
              <input name="timezone" required maxLength={64} defaultValue={Intl.DateTimeFormat().resolvedOptions().timeZone} />
            </label>
          </div>
        </div>
        <div className="automation-form-footer">
          <button
            type="submit"
            className="automation-button automation-primary"
            disabled={kind === 'unf_orders' && !orderStatus}
          >
            Сохранить и проверить
          </button>
        </div>
      </fieldset>
    </form>
  )
}
