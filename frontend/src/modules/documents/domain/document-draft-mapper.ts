import type { DocumentBaseDocument, DocumentContract, DocumentData, DocumentKind, DocumentDraft, DocumentIssue, DocumentItem, DocumentMatch, DocumentParty, PartyCandidate, RecordCandidate, UnitChoice, WarehouseChoice } from './document-draft'
import { readDocumentCash } from './document-cash'
import { emptyDocumentData, processingStatuses } from './document-processing'
import { array, boolean, choice, integer, nullableString, number, record, string } from './document-draft-reader'

const matches = ['found', 'matched', 'missing', 'ambiguous'] as const

export function mapDocumentDrafts(value: unknown): readonly DocumentDraft[] {
  return array(value, 'documents').map(mapDocumentDraft)
}

export function mapDocumentDraft(value: unknown): DocumentDraft {
  const source = record(value, 'document')
  const processingStatus = source.processing_status === null || source.processing_status === undefined
    ? 'completed'
    : choice(source.processing_status, processingStatuses, 'document.processing_status')
  return {
    id: integer(source.id, 'document.id'),
    integrationId: integer(source.integration_id, 'document.integration_id'),
    fileName: string(source.file_name, 'document.file_name'),
    profile: string(source.profile, 'document.profile'),
    status: choice(source.status, ['draft', 'written'], 'document.status'),
    ready: boolean(source.ready, 'document.ready'),
    processingStatus,
    processingError: optionalKey(source.processing_error, 'document.processing_error'),
    data: processingStatus === 'completed' ? mapData(source.data, source.kinds) : emptyDocumentData,
    issues: array(source.issues, 'document.issues').map(mapIssue),
    onecNumber: nullableString(source.onec_number, 'document.onec_number'),
    writtenAt: nullableString(source.written_at, 'document.written_at'),
    createdAt: string(source.created_at, 'document.created_at'),
  }
}

function mapData(value: unknown, kinds: unknown): DocumentData {
  const source = record(value, 'document.data')
  return {
    type: string(source.type, 'document.data.type'),
    kinds: kinds === undefined ? [] : array(kinds, 'document.kinds').map(mapKind),
    number: string(source.number, 'document.data.number'),
    date: string(source.date, 'document.data.date'),
    counterparty: mapParty(source.counterparty, 'document.data.counterparty'),
    buyer: mapParty(source.buyer, 'document.data.buyer'),
    contract: mapContract(source.contract),
    ...(source.cash === undefined ? {} : { cash: readDocumentCash(source.cash) }),
    baseDocument: mapBaseDocument(source.base_document),
    vatTotal: source.vat_total === undefined ? 0 : number(source.vat_total, 'document.data.vat_total'),
    items: array(source.items, 'document.data.items').map(mapItem),
    units: source.units === undefined ? [] : array(source.units, 'document.data.units').map(mapUnit),
    unitMode: source.unit_mode === undefined ? 'view' : choice(source.unit_mode, ['edit', 'view', 'none'], 'document.data.unit_mode'),
    warehouses: source.warehouses === undefined ? [] : array(source.warehouses, 'document.data.warehouses').map(mapWarehouse),
    warehouseMode: source.warehouse_mode === undefined ? 'none' : choice(source.warehouse_mode, ['none', 'items', 'header'], 'document.data.warehouse_mode'),
    warehouseKey: optionalKey(source.warehouse_key, 'document.data.warehouse_key'),
    warehouseName: optionalKey(source.warehouse_name, 'document.data.warehouse_name'),
    total: number(source.total, 'document.data.total'),
  }
}

function mapKind(value: unknown, index: number): DocumentKind {
  const path = `document.kinds.${index}`
  const source = record(value, path)
  return {
    key: string(source.key, `${path}.key`),
    label: string(source.label, `${path}.label`),
    shortLabel: string(source.short_label, `${path}.short_label`),
    direction: choice(source.direction, ['purchase', 'sale'], `${path}.direction`),
    itemsPart: nullableString(source.items_part, `${path}.items_part`),
    counterpartyLabel: string(source.counterparty_label, `${path}.counterparty_label`),
    organizationLabel: string(source.organization_label, `${path}.organization_label`),
    usesUnits: boolean(source.uses_units, `${path}.uses_units`),
    usesWarehouse: boolean(source.uses_warehouse, `${path}.uses_warehouse`),
    hasItems: boolean(source.has_items, `${path}.has_items`),
    ...(source.mixed_items === undefined ? {} : { mixedItems: boolean(source.mixed_items, `${path}.mixed_items`) }),
    correction: source.correction === undefined ? false : boolean(source.correction, `${path}.correction`),
    requiresBasis: source.requires_basis === undefined ? source.correction === true : boolean(source.requires_basis, `${path}.requires_basis`),
    vatTotal: source.vat_total === undefined ? false : boolean(source.vat_total, `${path}.vat_total`),
  }
}

function mapUnit(value: unknown, index: number): UnitChoice {
  const path = `document.data.units.${index}`
  const source = record(value, path)
  return { key: string(source.key, `${path}.key`), name: string(source.name, `${path}.name`) }
}

function mapWarehouse(value: unknown, index: number): WarehouseChoice {
  const path = `document.data.warehouses.${index}`
  const source = record(value, path)
  return { key: string(source.key, `${path}.key`), name: string(source.name, `${path}.name`) }
}

function mapParty(value: unknown, path: string): DocumentParty {
  const source = record(value, path)
  return {
    name: string(source.name, `${path}.name`),
    inn: string(source.inn, `${path}.inn`),
    kpp: string(source.kpp, `${path}.kpp`),
    refKey: nullableString(source.ref_key, `${path}.ref_key`),
    catalogName: source.catalog_name === undefined ? null : nullableString(source.catalog_name, `${path}.catalog_name`),
    chosenKey: optionalKey(source.chosen_key, `${path}.chosen_key`),
    candidates: source.candidates === undefined ? [] : array(source.candidates, `${path}.candidates`).map((entry, index) => mapCandidate(entry, `${path}.candidates.${index}`)),
    match: mapMatch(source.match, `${path}.match`),
  }
}

function mapCandidate(value: unknown, path: string): PartyCandidate {
  const source = record(value, path)
  return {
    key: string(source.key, `${path}.key`),
    name: string(source.name, `${path}.name`),
    inn: string(source.inn, `${path}.inn`),
    kpp: string(source.kpp, `${path}.kpp`),
  }
}

function mapContract(value: unknown): DocumentContract {
  const source = record(value, 'document.data.contract')
  return {
    number: source.number === undefined ? '' : string(source.number, 'document.data.contract.number'),
    date: source.date === undefined ? '' : string(source.date, 'document.data.contract.date'),
    catalogName: optionalKey(source.catalog_name, 'document.data.contract.catalog_name'),
    refKey: nullableString(source.ref_key, 'document.data.contract.ref_key'),
    chosenKey: optionalKey(source.chosen_key, 'document.data.contract.chosen_key'),
    candidates: mapRecordCandidates(source.candidates, 'document.data.contract.candidates'),
    match: choice(source.match, [...matches, 'mismatch', 'unavailable'], 'document.data.contract.match'),
  }
}

function mapBaseDocument(value: unknown): DocumentBaseDocument {
  if (value === undefined) {
    return { number: '', date: '', refKey: null, chosenKey: null, candidates: [], match: 'missing' }
  }
  const source = record(value, 'document.data.base_document')
  return {
    number: string(source.number, 'document.data.base_document.number'),
    date: string(source.date, 'document.data.base_document.date'),
    refKey: nullableString(source.ref_key, 'document.data.base_document.ref_key'),
    chosenKey: optionalKey(source.chosen_key, 'document.data.base_document.chosen_key'),
    candidates: mapRecordCandidates(source.candidates, 'document.data.base_document.candidates'),
    match: mapMatch(source.match, 'document.data.base_document.match'),
  }
}

function mapItem(value: unknown, index: number): DocumentItem {
  const path = `document.data.items.${index}`
  const source = record(value, path)
  return {
    name: string(source.name, `${path}.name`),
    ...(source.line_type == null ? {} : { lineType: choice(source.line_type, ['goods', 'services'], `${path}.line_type`) }),
    quantity: number(source.quantity, `${path}.quantity`),
    price: number(source.price, `${path}.price`),
    amount: number(source.amount, `${path}.amount`),
    beforeQuantity: source.before_quantity === undefined ? 0 : number(source.before_quantity, `${path}.before_quantity`),
    beforePrice: source.before_price === undefined ? 0 : number(source.before_price, `${path}.before_price`),
    beforeAmount: source.before_amount === undefined ? 0 : number(source.before_amount, `${path}.before_amount`),
    vatRate: string(source.vat_rate, `${path}.vat_rate`),
    unit: source.unit === undefined ? '' : string(source.unit, `${path}.unit`),
    unitKey: optionalKey(source.unit_key, `${path}.unit_key`),
    unitName: optionalKey(source.unit_name, `${path}.unit_name`),
    catalogUnitKey: optionalKey(source.catalog_unit_key, `${path}.catalog_unit_key`),
    unitChoices: source.unit_choices === undefined || source.unit_choices === null ? null : array(source.unit_choices, `${path}.unit_choices`).map((entry, position) => mapUnit(entry, position)),
    warehouseKey: optionalKey(source.warehouse_key, `${path}.warehouse_key`),
    warehouseName: optionalKey(source.warehouse_name, `${path}.warehouse_name`),
    refKey: nullableString(source.ref_key, `${path}.ref_key`),
    chosenKey: optionalKey(source.chosen_key, `${path}.chosen_key`),
    candidates: mapRecordCandidates(source.candidates, `${path}.candidates`),
    match: mapMatch(source.match, `${path}.match`),
  }
}

function mapRecordCandidates(value: unknown, path: string): readonly RecordCandidate[] {
  if (value === undefined) {
    return []
  }
  return array(value, path).map((entry, index) => {
    const source = record(entry, `${path}.${index}`)
    return {
      key: string(source.key, `${path}.${index}.key`),
      name: string(source.name, `${path}.${index}.name`),
      details: string(source.details, `${path}.${index}.details`),
    }
  })
}

function optionalKey(value: unknown, path: string): string | null {
  return value === undefined ? null : nullableString(value, path)
}

function mapIssue(value: unknown, index: number): DocumentIssue {
  const path = `document.issues.${index}`
  const source = record(value, path)
  return {
    level: choice(source.level, ['error', 'warning'], `${path}.level`),
    field: string(source.field, `${path}.field`),
    message: string(source.message, `${path}.message`),
  }
}

function mapMatch(value: unknown, path: string): DocumentMatch {
  return choice(value, matches, path)
}
