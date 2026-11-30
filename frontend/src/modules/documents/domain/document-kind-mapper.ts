import type { DocumentKind } from './document-draft'
import { boolean, choice, nullableString, record, string } from './document-draft-reader'

export function mapKind(value: unknown, index: number): DocumentKind {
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
