import { Select } from '../../../shared/ui/select'
import type { CandidateOption } from '../domain/party-candidates'

export function CandidatePicker({ options, value, ariaLabel = 'Выбрать запись из 1С', hint = 'В 1С найдено несколько записей с такими данными. Выберите нужную, документ сохранится сразу.', onChoose }: {
  options: readonly CandidateOption[]
  value: string | null
  ariaLabel?: string
  hint?: string
  onChoose: (key: string) => void
}) {
  return (
    <div className="document-editor-candidates" role="group" aria-label={hint}>
      <span>{hint}</span>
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
