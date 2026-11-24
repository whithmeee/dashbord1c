import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { DatePicker } from '../../../shared/ui/calendar-field'
import './document-editor.css'
import { addVat, amountsDifference, itemsSum } from '../domain/document-amounts'
import type { DocumentData, DocumentItem, DocumentParty } from '../domain/document-draft'
import { assignWarehouse, NO_WAREHOUSE, warehouseOptions } from '../domain/document-warehouses'
import { kindOf } from '../domain/document-kinds'
import { choicesOf, NO_UNIT, unitDiffers, unitOptions, withUnit } from '../domain/item-units'
import { Select } from '../../../shared/ui/select'
import { needsChoice, withChosen } from '../domain/party-candidates'
import { DocumentAmountsFix } from './document-amounts-fix'
import { PartyCandidates } from './party-candidates'

export function DocumentEditor({ data, disabled, onSave }: {
  data: DocumentData
  disabled: boolean
  onSave: (data: DocumentData) => void
}) {
  const [value, setValue] = useState<DocumentData>(data)

  useEffect(() => setValue(data), [data])

  function party(key: 'counterparty' | 'buyer', field: keyof Pick<DocumentParty, 'name' | 'inn' | 'kpp'>, next: string) {
    setValue((current) => ({ ...current, [key]: { ...current[key], [field]: next } }))
  }

  function choose(key: 'counterparty' | 'buyer', chosenKey: string) {
    const next = { ...value, [key]: withChosen(value[key], chosenKey) }
    setValue(next)
    onSave(next)
  }

  function item(index: number, field: keyof Pick<DocumentItem, 'name' | 'quantity' | 'price' | 'amount'>, next: string) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index
        ? { ...entry, [field]: field === 'name' ? next : numeric(next) }
        : entry),
    }))
  }

  function unit(index: number, next: string) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index ? withUnit(entry, current.units, next) : entry),
    }))
  }

  function warehouse(index: number | null, next: string) {
    setValue((current) => assignWarehouse(current, index, next))
  }

  function raiseWithVat(rate: number, indexes: readonly number[]) {
    setValue((current) => ({ ...current, items: addVat(current.items, rate, indexes) }))
  }

  function matchTotalToItems() {
    setValue((current) => ({ ...current, total: itemsSum(current.items) }))
  }

  function submit(event: FormEvent) {
    event.preventDefault()
    onSave(value)
  }

  return (
    <form className="document-editor" onSubmit={submit}>
      {value.kinds.length > 0 && (
        <Field label="Вид документа">
          <Select
            ariaLabel="Вид документа"
            value={value.type}
            options={value.kinds.map(({ key, label }) => ({ value: key, label }))}
            onValueChange={(type) => setValue({ ...value, type })}
          />
        </Field>
      )}
      <div className="document-editor-grid">
        <Field label="Номер"><input value={value.number} onChange={(event) => setValue({ ...value, number: event.target.value })} /></Field>
        <Field label="Дата"><DatePicker ariaLabel="Дата документа" value={value.date} onValueChange={(date) => setValue({ ...value, date })} /></Field>
        <Field label="Сумма"><input type="number" min="0" step="0.01" value={value.total} onChange={(event) => setValue({ ...value, total: numeric(event.target.value) })} /></Field>
      </div>
      <PartyFields title={kindOf(value).counterpartyLabel} party={value.counterparty} onChange={(field, next) => party('counterparty', field, next)} onChoose={(chosen) => choose('counterparty', chosen)} />
      <PartyFields title={kindOf(value).organizationLabel} party={value.buyer} onChange={(field, next) => party('buyer', field, next)} onChoose={(chosen) => choose('buyer', chosen)} />
      {value.warehouseMode === 'header' && (
        <WarehouseField
          label="Склад для всех позиций"
          value={value.warehouseKey ?? NO_WAREHOUSE}
          warehouses={value.warehouses}
          onChange={(next) => warehouse(null, next)}
        />
      )}
      {kindOf(value).hasItems && value.items.length > 0 && (
        <section className="document-editor-items">
          <h3>Позиции</h3>
          {value.items.map((entry, index) => (
            <div className={value.warehouseMode === 'items' ? 'document-editor-item document-editor-item-with-warehouse' : 'document-editor-item'} key={`${index}-${entry.name}`}>
              <Field label={`Позиция ${index + 1}`}><input value={entry.name} onChange={(event) => item(index, 'name', event.target.value)} /></Field>
              {value.unitMode !== 'none' && (
                <UnitField item={entry} index={index} editable={value.unitMode === 'edit'} options={unitOptions(choicesOf(entry, value.units))} onChange={(next) => unit(index, next)} />
              )}
              {value.warehouseMode === 'items' && (
                <WarehouseField
                  label={`Склад, позиция ${index + 1}`}
                  value={entry.warehouseKey ?? NO_WAREHOUSE}
                  warehouses={value.warehouses}
                  onChange={(next) => warehouse(index, next)}
                />
              )}
              <Field label="Количество"><input type="number" min="0" step="0.0001" value={entry.quantity} onChange={(event) => item(index, 'quantity', event.target.value)} /></Field>
              <Field label="Цена"><input type="number" min="0" step="0.01" value={entry.price} onChange={(event) => item(index, 'price', event.target.value)} /></Field>
              <Field label="Сумма"><input type="number" min="0" step="0.01" value={entry.amount} onChange={(event) => item(index, 'amount', event.target.value)} /></Field>
            </div>
          ))}
        </section>
      )}
      {kindOf(value).hasItems && value.items.length > 0 && amountsDifference(value.items, value.total) !== 0 && (
        <DocumentAmountsFix items={value.items} total={value.total} onAddVat={raiseWithVat} onMatchTotal={matchTotalToItems} />
      )}
      <button className="cabinet-button" type="submit" disabled={disabled}>Сохранить и проверить</button>
    </form>
  )
}

function WarehouseField({ label, value, warehouses, onChange }: {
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

function UnitField({ item, index, editable, options, onChange }: {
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

function PartyFields({ title, party, onChange, onChoose }: {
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
      {needsChoice(party) && <PartyCandidates party={party} onChoose={onChoose} />}
    </section>
  )
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return <label className="document-editor-field"><span>{label}</span>{children}</label>
}

function numeric(value: string): number {
  const parsed = Number(value)
  return Number.isFinite(parsed) ? parsed : 0
}
