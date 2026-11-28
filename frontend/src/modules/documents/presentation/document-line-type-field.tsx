import { Select } from '../../../shared/ui/select'
import type { DocumentLineType } from '../domain/document-draft'
import { Field } from './document-editor-fields'

const lineTypes = [
  { value: 'goods', label: 'Товар' },
  { value: 'services', label: 'Услуга' },
] as const

export function DocumentLineTypeField({ index, value, onChange }: {
  index: number
  value?: DocumentLineType | null
  onChange: (value: DocumentLineType) => void
}) {
  return (
    <Field label="Тип позиции">
      <Select
        ariaLabel={`Тип позиции ${index + 1}`}
        value={value ?? ''}
        options={lineTypes}
        placeholder="Выберите тип"
        onValueChange={(next) => { if (next === 'goods' || next === 'services') onChange(next) }}
      />
    </Field>
  )
}
