import type { ReactNode } from 'react'
import { Select } from '../../../shared/ui/select'
import type { DocumentData, DocumentItem, DocumentParty } from '../domain/document-draft'
import { NO_UNIT, unitDiffers } from '../domain/item-units'
import type { unitOptions } from '../domain/item-units'
import { candidateOptions, needsChoice } from '../domain/party-candidates'
import { warehouseOptions } from '../domain/document-warehouses'
import { CandidatePicker } from './candidate-picker'

export function Field({ label, children }: { label: string; children: ReactNode }) {
  return <label className="document-editor-field"><span>{label}</span>{children}</label>
}

export function WarehouseField({ label, value, warehouses, onChange }: {
  label: string
  value: string
  warehouses: DocumentData['warehouses']
  onChange: (value: string) => void
}) {
  return (
    <div className="document-editor-field">
      <span>{label}</span>
      <Select ariaLabel={label} value={value} options={warehouseOptions(warehouses)} onValueChange={onChange} />
    </div>
  )
}

export function UnitField({ item, index, editable, options, onChange }: {
  item: DocumentItem
  index: number
  editable: boolean
  options: ReturnType<typeof unitOptions>
  onChange: (value: string) => void
}) {
  return (
    <div className="document-editor-field">
      <span>Ед. изм.</span>
      {editable
        ? <Select ariaLabel={`Единица измерения, позиция ${index + 1}`} value={item.unitKey ?? NO_UNIT} options={options} onValueChange={onChange} />
        : <output className="document-editor-unit-value" aria-label={`Единица измерения, позиция ${index + 1}`}>{item.unitName ?? item.unit ?? '—'}</output>}
      {unitDiffers(item) && <small className="document-editor-unit-note">В УПД: {item.unit}</small>}
    </div>
  )
}

export function PartyFields({ title, party, onChange, onChoose }: {
  title: string
  party: DocumentParty
  onChange: (field: 'name' | 'inn' | 'kpp', value: string) => void
  onChoose: (key: string) => void
}) {
  return (
    <section className="document-editor-party">
      <h3>{title}</h3>
      <div className="document-editor-grid">
        <Field label="Название"><input value={party.name} onChange={(event) => onChange('name', event.target.value)} /></Field>
        <Field label="ИНН"><input value={party.inn} onChange={(event) => onChange('inn', event.target.value)} /></Field>
        <Field label="КПП"><input value={party.kpp} onChange={(event) => onChange('kpp', event.target.value)} /></Field>
      </div>
      {needsChoice(party) && <CandidatePicker options={candidateOptions(party)} value={party.chosenKey} onChoose={onChoose} />}
    </section>
  )
}
