import type { BuyerSettlement, DebtDocument, DebtPage, DebtPosition, ReceivablesDebt, ReceivablesDebtDocuments } from './receivables-debt'
import type { MonthCloseCheckStatus } from '../../month-close/domain/month-close'
import type { ReceivablesAging, ReceivablesBucket, ReceivablesCheck, ReceivablesDetails, ReceivablesIssue, ReceivablesSummary } from './receivables'

const statuses = ['ok', 'warning', 'critical'] as const

export function mapReceivablesSummary(value: unknown): ReceivablesSummary {
  const source = record(value, 'receivables')
  return {
    integrationId: integer(source.integration_id, 'receivables.integration_id'),
    month: text(source.month, 'receivables.month'),
    generatedAt: text(source.generated_at, 'receivables.generated_at'),
    ...(source.snapshot_id === undefined ? {} : { snapshotId: text(source.snapshot_id, 'receivables.snapshot_id') }),
    shipped: money(source.shipped, 'receivables.shipped'),
    paid: money(source.paid, 'receivables.paid'),
    outstanding: money(source.outstanding, 'receivables.outstanding'),
    debtorsTotal: integer(source.debtors_total, 'receivables.debtors_total'),
    counterpartiesTotal: integer(source.counterparties_total, 'receivables.counterparties_total'),
    checks: list(source.checks, 'receivables.checks').map(mapCheck),
    ...(source.basis === 'settlements' ? { basis: 'settlements' } : {}),
    ...(source.aging ? { aging: mapAging(source.aging) } : {}),
  }
}

function mapAging(value: unknown): ReceivablesAging {
  const source = record(value, 'receivables.aging')
  return {
    asOf: text(source.as_of, 'receivables.aging.as_of'),
    complete: source.complete === true,
    months: integer(source.months, 'receivables.aging.months'),
    total: money(source.total, 'receivables.aging.total'),
    debtors: integer(source.debtors, 'receivables.aging.debtors'),
    buckets: list(source.buckets, 'receivables.aging.buckets').map((bucket, index): ReceivablesBucket => {
      const path = `receivables.aging.buckets.${index}`
      const item = record(bucket, path)
      return { key: text(item.key, `${path}.key`), label: text(item.label, `${path}.label`), amount: money(item.amount, `${path}.amount`) }
    }),
  }
}

function mapBuckets(value: unknown, path: string): Readonly<Record<string, number>> {
  return Object.fromEntries(Object.entries(record(value, path)).map(([key, amount]) => [key, money(amount, `${path}.${key}`)]))
}

export function mapReceivablesDetails(value: unknown): ReceivablesDetails {
  const source = record(value, 'receivablesDetails')
  return {
    check: text(source.check, 'receivablesDetails.check'),
    total: integer(source.total, 'receivablesDetails.total'),
    items: list(source.items, 'receivablesDetails.items').map(mapIssue),
  }
}

export function mapReceivablesDebt(value: unknown): ReceivablesDebt {
  const source = record(value, 'receivablesDebt')
  return {
    ...debtPage(source, (value): DebtPosition => {
      const row = record(value, 'debtPosition')
      return {
        key: text(row.counterparty_key, 'debtPosition.key'),
        name: text(row.counterparty, 'debtPosition.name'),
        opening: row.opening === null ? null : money(row.opening, 'debtPosition.opening'),
        shipped: money(row.shipped, 'debtPosition.shipped'),
        paid: money(row.paid, 'debtPosition.paid'),
        excludedNegative: money(row.excluded_negative, 'debtPosition.excludedNegative'),
        outstanding: money(row.outstanding, 'debtPosition.outstanding'),
        reason: text(row.reason, 'debtPosition.reason'),
        openUrl: optionalText(row.open_url, 'debtPosition.openUrl'),
        ...(row.settlement ? { settlement: mapSettlement(row.settlement) } : {}),
      }
    }),
    outstanding: money(source.outstanding, 'receivablesDebt.outstanding'),
  }
}

export function mapReceivablesDebtDocuments(value: unknown): ReceivablesDebtDocuments {
  const source = record(value, 'receivablesDebtDocuments')
  if (source.state !== 'available' && source.state !== 'unavailable' && source.state !== 'changed') throw invalid('debt document state is unknown')
  return {
    ...debtPage(source, (value): DebtDocument => {
      const row = record(value, 'debtDocument')
      if (row.direction !== 'shipped' && row.direction !== 'paid') throw invalid('debt document direction is unknown')
      return {
        direction: row.direction,
        date: text(row.date, 'debtDocument.date'),
        number: text(row.number, 'debtDocument.number'),
        amount: money(row.amount, 'debtDocument.amount'),
        openUrl: optionalText(row.open_url, 'debtDocument.openUrl'),
      }
    }),
    state: source.state,
  }
}

function debtPage<T>(source: Record<string, unknown>, item: (row: unknown) => T): DebtPage<T> {
  return {
    total: integer(source.total, 'debtPage.total'),
    page: integer(source.page, 'debtPage.page'),
    pageSize: integer(source.page_size, 'debtPage.page_size'),
    items: list(source.items, 'debtPage.items').map(item),
  }
}

function mapCheck(value: unknown, index: number): ReceivablesCheck {
  const path = `receivables.checks.${index}`
  const source = record(value, path)
  return {
    key: text(source.key, `${path}.key`),
    label: text(source.label, `${path}.label`),
    count: integer(source.count, `${path}.count`),
    status: status(source.status, `${path}.status`),
  }
}

function mapIssue(value: unknown, index: number): ReceivablesIssue {
  const path = `receivablesDetails.items.${index}`
  const source = record(value, path)
  return {
    check: text(source.check, `${path}.check`),
    counterpartyKey: text(source.counterparty_key, `${path}.counterparty_key`),
    counterparty: text(source.counterparty, `${path}.counterparty`),
    shipped: money(source.shipped, `${path}.shipped`),
    paid: money(source.paid, `${path}.paid`),
    outstanding: money(source.outstanding, `${path}.outstanding`),
    message: text(source.message, `${path}.message`),
    ...(source.settlement ? { settlement: mapSettlement(source.settlement) } : {}),
    openUrl: optionalText(source.open_url, `${path}.open_url`),
    ...(source.buckets ? { buckets: mapBuckets(source.buckets, `${path}.buckets`) } : {}),
  }
}

function mapSettlement(value: unknown): BuyerSettlement {
  const source = record(value, 'settlement')
  return {
    debt: money(source.debt, 'settlement.debt'),
    advance: money(source.advance, 'settlement.advance'),
    due: money(source.due, 'settlement.due'),
    asOf: text(source.as_of, 'settlement.asOf'),
  }
}

function record(value: unknown, path: string): Record<string, unknown> {
  if (!value || typeof value !== 'object' || Array.isArray(value)) throw invalid(`${path} must be an object`)
  return value as Record<string, unknown>
}

function list(value: unknown, path: string): readonly unknown[] {
  if (!Array.isArray(value)) throw invalid(`${path} must be an array`)
  return value
}

function text(value: unknown, path: string): string {
  if (typeof value !== 'string') throw invalid(`${path} must be a string`)
  return value
}

function optionalText(value: unknown, path: string): string | null {
  return value === null || value === undefined ? null : text(value, path)
}

function integer(value: unknown, path: string): number {
  if (!Number.isInteger(value)) throw invalid(`${path} must be an integer`)
  return value as number
}

function money(value: unknown, path: string): number {
  if (typeof value !== 'number' || !Number.isFinite(value)) throw invalid(`${path} must be a number`)
  return value
}

function status(value: unknown, path: string): MonthCloseCheckStatus {
  if (!statuses.includes(value as MonthCloseCheckStatus)) throw invalid(`${path} is unknown`)
  return value as MonthCloseCheckStatus
}

function invalid(message: string): Error {
  return new Error(`Invalid receivables response: ${message}`)
}
