import { Select } from '../../../shared/ui/select'
import { cashOperation, emptyDocumentCash, type DocumentCash } from '../domain/document-cash'
import { Field } from './document-editor-fields'

export function CashOrderFields({ type, cash = emptyDocumentCash, onChange }: {
  type: string
  cash?: DocumentCash
  onChange: (next: DocumentCash) => void
}) {
  const operation = cashOperation(type)
  if (!operation) return null

  return (
    <section className="document-editor-party" data-testid="cash-order-fields">
      <div className="document-editor-grid">
        <Field label="Вид операции">
          <Select
            ariaLabel="Вид кассовой операции"
            value={cash.operation === operation.value ? cash.operation : ''}
            placeholder="Выберите операцию"
            options={[operation]}
            onValueChange={(value) => onChange({ ...cash, operation: value })}
          />
        </Field>
        {cash.options.length > 0 && (
          <Field label="Касса">
            <Select
              ariaLabel="Касса"
              value={cash.cashKey ?? ''}
              placeholder="Выберите кассу"
              options={cash.options.map(({ key, name }) => ({ value: key, label: name }))}
              onValueChange={(key) => onChange({ ...cash, cashKey: key })}
            />
          </Field>
        )}
        <Field label="Основание"><input maxLength={500} value={cash.base} onChange={(event) => onChange({ ...cash, base: event.target.value })} /></Field>
        <Field label="Назначение"><input maxLength={500} value={cash.purpose} onChange={(event) => onChange({ ...cash, purpose: event.target.value })} /></Field>
        <Field label="Приложение"><input maxLength={500} value={cash.application} onChange={(event) => onChange({ ...cash, application: event.target.value })} /></Field>
        <Field label="Ставка НДС"><input maxLength={20} value={cash.vatRate} onChange={(event) => onChange({ ...cash, vatRate: event.target.value })} /></Field>
      </div>
    </section>
  )
}
