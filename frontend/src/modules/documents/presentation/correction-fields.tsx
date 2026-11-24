import { DatePicker } from '../../../shared/ui/calendar-field'
import type { DocumentBaseDocument, DocumentItem } from '../domain/document-draft'
import { needsRecordChoice, recordOptions } from '../domain/record-candidates'
import { CandidatePicker } from './candidate-picker'
import { numeric } from '../domain/numeric-input'
import { Field } from './document-editor-fields'

export type BeforeField = keyof Pick<DocumentItem, 'beforeQuantity' | 'beforePrice' | 'beforeAmount'>

const baseStatus: Record<DocumentBaseDocument['match'], string> = {
  found: 'Найден в 1С',
  matched: 'Подобран, проверьте',
  missing: 'Не найден в 1С',
  ambiguous: 'Несколько в 1С, выберите',
}

export function BaseDocumentFields({ base, onChange, onChoose }: {
  base: DocumentBaseDocument
  onChange: (field: 'number' | 'date', value: string) => void
  onChoose: (key: string) => void
}) {
  return (
    <section className="document-editor-party">
      <h3>Исходный документ</h3>
      <div className="document-editor-grid">
        <Field label="Номер исходного документа"><input value={base.number} onChange={(event) => onChange('number', event.target.value)} /></Field>
        <Field label="Дата исходного документа"><DatePicker ariaLabel="Дата исходного документа" value={base.date} onValueChange={(date) => onChange('date', date)} /></Field>
        <output className="document-editor-base-status">В 1С: {baseStatus[base.match]}</output>
      </div>
      {needsRecordChoice(base) && <CandidatePicker options={recordOptions(base)} value={base.chosenKey} ariaLabel="Выбрать исходный документ" onChoose={onChoose} />}
    </section>
  )
}

export function BeforeFields({ item, index, onChange }: {
  item: DocumentItem
  index: number
  onChange: (field: BeforeField, value: number) => void
}) {
  return (
    <div className="document-editor-item document-editor-item-before">
      <Field label={`Было: количество, позиция ${index + 1}`}><input type="number" min="0" step="0.0001" value={item.beforeQuantity} onChange={(event) => onChange('beforeQuantity', numeric(event.target.value))} /></Field>
      <Field label={`Было: цена, позиция ${index + 1}`}><input type="number" min="0" step="0.01" value={item.beforePrice} onChange={(event) => onChange('beforePrice', numeric(event.target.value))} /></Field>
      <Field label={`Было: сумма, позиция ${index + 1}`}><input type="number" min="0" step="0.01" value={item.beforeAmount} onChange={(event) => onChange('beforeAmount', numeric(event.target.value))} /></Field>
    </div>
  )
}
