import { Select } from '../../../shared/ui/select'
import type { CandidateOption } from '../domain/party-candidates'

export function CandidatePicker({ options, value, ariaLabel = 'Выбрать запись из 1С', onChoose }: {
  options: readonly CandidateOption[]
  value: string | null
  ariaLabel?: string
  onChoose: (key: string) => void
}) {
  return (
    <div className="document-editor-candidates" role="group" aria-label="Найдено несколько записей в 1С">
      <span>В 1С найдено несколько записей с такими данными. Выберите нужную, документ сохранится сразу.</span>
      <Select
        ariaLabel={ariaLabel}
        value={value ?? ''}
        placeholder="Выберите запись"
        options={options}
        onValueChange={onChoose}
      />
    </div>
  )
}
