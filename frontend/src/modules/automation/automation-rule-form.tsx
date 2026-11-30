import type { FormEvent } from 'react'
import type { AutomationKind, AutomationWorkspace, RuleInput } from './automation-gateway'

type Props = Pick<AutomationWorkspace, 'integrations' | 'employees'> & {
  kind?: AutomationKind
  disabled: boolean
  onCreate: (input: RuleInput) => void
}

export function AutomationRuleForm({ integrations, employees, kind = 'receivables', disabled, onCreate }: Props) {
  if (!integrations.length) {
    return <p>Подключите базу 1С, чтобы создать правило.</p>
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    onCreate({
      integration_id: Number(values.get('integration')),
      employee_id: values.get('employee') === 'owner' ? null : Number(values.get('employee')),
      ...(kind === 'receivables' && {
        minimum_amount: Number(values.get('amount')),
        age: Number(values.get('age')),
      }),
      time: String(values.get('time')),
      timezone: String(values.get('timezone')).trim(),
      weekdays: values.get('frequency') === 'weekdays',
    })
  }

  return (
    <form onSubmit={submit}>
      <fieldset disabled={disabled} className="automation-form">
        <label>База 1С
          <select name="integration">
            {integrations.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
          </select>
        </label>
        <label>Ответственный
          <select name="employee" defaultValue="owner">
            <option value="owner">Назначить себе</option>
            {employees.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
          </select>
        </label>
        {kind === 'receivables' && <>
          <label>Возраст долга
            <select name="age" defaultValue="30">
              {[30, 60, 90].map((age) => <option key={age} value={age}>Свыше {age} дней</option>)}
            </select>
          </label>
          <label>Сумма такого долга больше, ₽
            <input name="amount" type="number" required min="0" step="0.01" defaultValue={100_000} />
          </label>
        </>}
        <label>Дни проверки
          <select name="frequency" defaultValue="weekdays">
            <option value="weekdays">По будням</option>
            <option value="daily">Каждый день</option>
          </select>
        </label>
        <label>Время проверки
          <input name="time" type="time" required defaultValue="09:00" />
        </label>
        <label>Часовой пояс
          <input name="timezone" required maxLength={64} defaultValue={Intl.DateTimeFormat().resolvedOptions().timeZone} />
        </label>
        <button type="submit">Сохранить и проверить</button>
      </fieldset>
    </form>
  )
}
