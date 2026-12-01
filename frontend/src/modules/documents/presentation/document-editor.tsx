import { useEffect, useState, type FormEvent } from 'react'
import { DatePicker } from '../../../shared/ui/calendar-field'
import './document-editor.css'
import { addVat, amountsDifference, itemsSum } from '../domain/document-amounts'
import type { DocumentData, DocumentItem, DocumentLineType, DocumentParty } from '../domain/document-draft'
import { assignWarehouse, NO_WAREHOUSE } from '../domain/document-warehouses'
import { kindOf } from '../domain/document-kinds'
import { choicesOf, unitOptions, withUnit } from '../domain/item-units'
import { Select } from '../../../shared/ui/select'
import { withChosen } from '../domain/party-candidates'
import { needsRecordChoice, recordOptions, withChosenRecord } from '../domain/record-candidates'
import { CandidatePicker } from './candidate-picker'
import { BaseDocumentFields, BeforeFields, type BeforeField } from './correction-fields'
import { CashOrderFields } from './cash-order-fields'
import { DocumentAmountsFix } from './document-amounts-fix'
import { DocumentLineTypeField } from './document-line-type-field'
import { ReconciliationSideField } from './reconciliation-fields'
import { Field, PartyFields, UnitField, WarehouseField } from './document-editor-fields'
import { StockTransferFields } from './stock-transfer-fields'
import { STOCK_TRANSFER } from '../domain/document-transfer'
import { numeric } from '../domain/numeric-input'

export function DocumentEditor({ data, disabled, profile, onSave }: {
  data: DocumentData
  disabled: boolean
  profile?: string
  onSave: (data: DocumentData) => void
}) {
  const [value, setValue] = useState<DocumentData>(data)

  useEffect(() => setValue(data), [data])
  const kind = kindOf(value)
  const act = value.reconciliation
  const transfer = value.type === STOCK_TRANSFER

  function party(key: 'counterparty' | 'buyer', field: keyof Pick<DocumentParty, 'name' | 'inn' | 'kpp'>, next: string) {
    setValue((current) => ({ ...current, [key]: { ...current[key], [field]: next } }))
  }

  function saveChosen(next: DocumentData) {
    setValue(next)
    onSave(next)
  }

  function chooseParty(key: 'counterparty' | 'buyer', chosenKey: string) {
    saveChosen({ ...value, [key]: withChosen(value[key], chosenKey) })
  }

  function chooseContract(chosenKey: string) {
    saveChosen({ ...value, contract: withChosenRecord(value.contract, chosenKey) })
  }

  function chooseItem(index: number, chosenKey: string) {
    saveChosen({ ...value, items: value.items.map((entry, entryIndex) => entryIndex === index ? withChosenRecord(entry, chosenKey) : entry) })
  }

  function baseDocument(field: 'number' | 'date', next: string) {
    setValue((current) => ({ ...current, baseDocument: { ...current.baseDocument, [field]: next } }))
  }

  function chooseBaseDocument(chosenKey: string) {
    saveChosen({ ...value, baseDocument: withChosenRecord(value.baseDocument, chosenKey) })
  }

  function before(index: number, field: BeforeField, next: number) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index ? { ...entry, [field]: next } : entry),
    }))
  }

  function item(index: number, field: keyof Pick<DocumentItem, 'name' | 'quantity' | 'price' | 'amount' | 'vatRate'>, next: string) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index
        ? { ...entry, [field]: field === 'name' || field === 'vatRate' ? next : numeric(next) }
        : entry),
    }))
  }

  function unit(index: number, next: string) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index ? withUnit(entry, current.units, next) : entry),
    }))
  }

  function changeLineType(index: number, lineType: DocumentLineType) {
    setValue((current) => ({
      ...current,
      items: current.items.map((entry, entryIndex) => entryIndex === index ? { ...entry, lineType } : entry),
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
      {value.kinds.length > 0 && !act && (
        <Field label="Вид документа">
          <Select
            ariaLabel="Вид документа"
            value={value.type}
            options={value.kinds.filter(({ key }) => key !== 'reconciliation').map(({ key, label }) => ({ value: key, label }))}
            onValueChange={(type) => setValue({ ...value, type })}
          />
        </Field>
      )}
      <div className="document-editor-grid">
        <Field label="Номер"><input value={value.number} onChange={(event) => setValue({ ...value, number: event.target.value })} /></Field>
        <Field label="Дата"><DatePicker ariaLabel="Дата документа" value={value.date} onValueChange={(date) => setValue({ ...value, date })} /></Field>
        {!act && !transfer && <Field label="Сумма"><input type="number" min="0" step="0.01" value={value.total} onChange={(event) => setValue({ ...value, total: numeric(event.target.value) })} /></Field>}
        {kindOf(value).vatTotal && (
          <Field label="Сумма НДС"><input type="number" min="0" step="0.01" value={value.vatTotal} onChange={(event) => setValue({ ...value, vatTotal: numeric(event.target.value) })} /></Field>
        )}
      </div>
      {act && <ReconciliationSideField act={act} onChange={(side) => setValue({ ...value, reconciliation: { ...act, side } })} />}
      <CashOrderFields type={value.type} cash={value.cash} onChange={(cash) => setValue((current) => ({ ...current, cash }))} />
      {kindOf(value).requiresBasis && <BaseDocumentFields base={value.baseDocument} onChange={baseDocument} onChoose={chooseBaseDocument} />}
      {!transfer && <PartyFields title={kind.counterpartyLabel} party={value.counterparty} onChange={(field, next) => party('counterparty', field, next)} onChoose={(chosen) => chooseParty('counterparty', chosen)} />}
      <PartyFields title={kindOf(value).organizationLabel} party={value.buyer} onChange={(field, next) => party('buyer', field, next)} onChoose={(chosen) => chooseParty('buyer', chosen)} />
      {transfer && <StockTransferFields data={value} onChange={(transfer) => setValue((current) => ({ ...current, transfer }))} />}
      {!transfer && needsRecordChoice(value.contract) && (
        <section className="document-editor-party">
          <h3>Договор</h3>
          <CandidatePicker options={recordOptions(value.contract)} value={value.contract.chosenKey} ariaLabel="Выбрать договор" hint="Подтвердите нужный договор. Если он относится к другой карточке, контрагент в черновике обновится." onChoose={chooseContract} />
        </section>
      )}
      {!transfer && value.warehouseMode === 'header' && (
        <WarehouseField
          label={kind.mixedItems ? 'Склад для товаров' : 'Склад для всех позиций'}
          value={value.warehouseKey ?? NO_WAREHOUSE}
          warehouses={value.warehouses}
          onChange={(next) => warehouse(null, next)}
        />
      )}
      {kindOf(value).hasItems && value.items.length > 0 && (
        <section className="document-editor-items">
          <h3>Позиции</h3>
          {value.items.map((entry, index) => (
            <div className="document-editor-item-block" key={`${index}-${entry.name}`}>
              {kind.mixedItems && <DocumentLineTypeField index={index} value={entry.lineType} onChange={(next) => changeLineType(index, next)} />}
              <div className={transfer ? 'document-editor-item document-editor-transfer-item' : value.warehouseMode === 'items' && (!kind.mixedItems || entry.lineType === 'goods')
                ? 'document-editor-item document-editor-item-with-warehouse'
                : 'document-editor-item'}>
                <Field label={`Позиция ${index + 1}`}><input value={entry.name} onChange={(event) => item(index, 'name', event.target.value)} /></Field>
                {value.unitMode !== 'none' && (!kind.mixedItems || entry.lineType === 'goods') && (
                  <UnitField item={entry} index={index} editable={value.unitMode === 'edit'} options={unitOptions(choicesOf(entry, value.units))} onChange={(next) => unit(index, next)} />
                )}
                {!transfer && value.warehouseMode === 'items' && (!kind.mixedItems || entry.lineType === 'goods') && (
                  <WarehouseField
                    label={`Склад, позиция ${index + 1}`}
                    value={entry.warehouseKey ?? NO_WAREHOUSE}
                    warehouses={value.warehouses}
                    onChange={(next) => warehouse(index, next)}
                  />
                )}
                <Field label="Количество"><input type="number" min="0" step="0.0001" value={entry.quantity} onChange={(event) => item(index, 'quantity', event.target.value)} /></Field>
                {!transfer && <>
                  <Field label="Цена"><input type="number" min="0" step="0.01" value={entry.price} onChange={(event) => item(index, 'price', event.target.value)} /></Field>
                  <Field label="Сумма"><input type="number" min="0" step="0.01" value={entry.amount} onChange={(event) => item(index, 'amount', event.target.value)} /></Field>
                </>}
                {profile === 'unf' && kindOf(value).correction && (
                  <Field label="Ставка НДС после изменения">
                    <input maxLength={20} value={entry.vatRate} onChange={(event) => item(index, 'vatRate', event.target.value)} />
                  </Field>
                )}
              </div>
              {kind.correction && <BeforeFields item={entry} index={index} onChange={(field, next) => before(index, field, next)} />}
              {needsRecordChoice(entry) && (
                <CandidatePicker options={recordOptions(entry)} value={entry.chosenKey} ariaLabel={`Выбрать запись, позиция ${index + 1}`} onChoose={(chosen) => chooseItem(index, chosen)} />
              )}
            </div>
          ))}
        </section>
      )}
      {!transfer && kind.hasItems && !kind.correction && value.items.length > 0 && amountsDifference(value.items, value.total) !== 0 && (
        <DocumentAmountsFix items={value.items} total={value.total} onAddVat={raiseWithVat} onMatchTotal={matchTotalToItems} />
      )}
      <button className="cabinet-button" type="submit" disabled={disabled}>Сохранить и проверить</button>
    </form>
  )
}
