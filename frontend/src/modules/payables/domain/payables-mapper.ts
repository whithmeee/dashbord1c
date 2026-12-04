import type { PayablesAmounts, PayablesNotice, PayablesOrganization, PayablesReport, PayablesSummary, PayablesSupplier } from './payables'
import { integer, list, money, optionalText, record, text } from './payables-reader'

export function mapPayablesReport(value: unknown): PayablesReport {
  const source = record(value, 'payables')
  const configuration = text(source.configuration, 'payables.configuration')
  if (configuration !== 'accounting' && configuration !== 'unf') throw new Error('Invalid payables response: unknown configuration')

  return {
    asOf: text(source.as_of, 'payables.as_of'),
    generatedAt: text(source.generated_at, 'payables.generated_at'),
    configuration,
    organization: optionalText(source.organization, 'payables.organization'),
    organizations: list(source.organizations, 'payables.organizations').map(mapOrganization),
    notices: list(source.notices, 'payables.notices').map(mapNotice),
    termsAvailable: source.terms_available === true,
    summary: mapSummary(source.summary, 'payables.summary'),
    selection: mapSummary(source.selection, 'payables.selection'),
    total: integer(source.total, 'payables.total'),
    page: integer(source.page, 'payables.page'),
    pageSize: integer(source.page_size, 'payables.page_size'),
    items: list(source.items, 'payables.items').map(mapSupplier),
  }
}

export function mapAmounts(value: unknown, path: string): PayablesAmounts {
  const source = record(value, path)
  return {
    debt: money(source.debt, `${path}.debt`),
    advance: money(source.advance, `${path}.advance`),
    due: money(source.due, `${path}.due`),
    overdue: money(source.overdue, `${path}.overdue`),
    today: money(source.today, `${path}.today`),
    future: money(source.future, `${path}.future`),
    unconfirmed: money(source.unconfirmed, `${path}.unconfirmed`),
  }
}

export function mapNotice(value: unknown, index: number): PayablesNotice {
  const source = record(value, `notices.${index}`)
  return { code: text(source.code, `notices.${index}.code`), message: text(source.message, `notices.${index}.message`) }
}

function mapSummary(value: unknown, path: string): PayablesSummary {
  return { ...mapAmounts(value, path), suppliers: integer(record(value, path).suppliers, `${path}.suppliers`) }
}

function mapSupplier(value: unknown, index: number): PayablesSupplier {
  const path = `payables.items.${index}`
  const source = record(value, path)
  return {
    key: text(source.key, `${path}.key`),
    name: text(source.name, `${path}.name`),
    openUrl: optionalText(source.open_url, `${path}.open_url`),
    ...mapAmounts(source, path),
  }
}

function mapOrganization(value: unknown, index: number): PayablesOrganization {
  const source = record(value, `payables.organizations.${index}`)
  return { id: text(source.id, `payables.organizations.${index}.id`), name: text(source.name, `payables.organizations.${index}.name`) }
}
