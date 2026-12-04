import type { ReactNode } from 'react'
import { act, create, type ReactTestRenderer, type ReactTestRendererJSON } from 'react-test-renderer'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { payablesGateway } from '../adapters/http-payables-gateway'
import type { PayablesQuery } from '../domain/payables'
import { mapPayablesReport } from '../domain/payables-mapper'
import { mapPayablesSupplierDetail } from '../domain/payables-detail-mapper'
import { payablesReportResponse, payablesSupplierResponse } from '../testing/payables-fixture'
import { PayablesSupplierDialog } from './payables-supplier-dialog'

vi.mock('../../../shared/ui/dialog', () => ({
  Dialog: ({ children }: { children: ReactNode }) => <>{children}</>,
  DialogContent: ({ children, title }: { children: ReactNode; title: string }) => <section><h2>{title}</h2>{children}</section>,
}))

vi.mock('../adapters/http-payables-gateway', () => ({ payablesGateway: { supplier: vi.fn() } }))

const query: PayablesQuery = { integrationId: 7, date: '2026-11-30', organization: 'org-1', search: 'иван', sort: 'name', direction: 'asc', page: 3 }
const supplier = mapPayablesReport(payablesReportResponse).items[0]

function text(node: ReactTestRendererJSON | ReactTestRendererJSON[] | string | null): string {
  if (node === null) return ''
  if (typeof node === 'string') return node
  if (Array.isArray(node)) return node.map(text).join(' ')
  return (node.children ?? []).map((child) => text(child)).join(' ')
}

async function open(detail: Promise<unknown>) {
  vi.mocked(payablesGateway.supplier).mockReturnValue(detail as never)
  let view!: ReactTestRenderer
  await act(async () => { view = create(<PayablesSupplierDialog query={query} supplier={supplier} onClose={() => undefined} />) })
  return view
}

describe('payables supplier dialog', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows the original debt, contracts, documents with a confirmed payment and links into 1C', async () => {
    const view = await open(Promise.resolve(mapPayablesSupplierDetail(payablesSupplierResponse)))
    const content = text(view.toJSON())

    expect(content).toContain('ООО Поставщик')
    expect(content).toContain('Долг по данным 1С')
    expect(content).toContain('Договор поставки № 7')
    expect(content).toContain('Приходная накладная № 000001 от 10.11.2026')
    expect(content).toContain('погашено')
    expect(content).toContain('Просрочено')
    expect(view.root.findAllByType('a').filter((link) => String(link.props.href).includes('Document.'))).toHaveLength(1)
    expect(content).toContain('Поставщик в 1С')
  })

  it('names the missing breakdown while the supplier total stays visible', async () => {
    const view = await open(Promise.resolve(mapPayablesSupplierDetail(payablesSupplierResponse)))
    const content = text(view.toJSON())

    expect(content).toContain('Договор не указан в 1С')
    expect(content).toContain('документальную разбивку подтвердить нельзя')
    expect(content).toContain('200,00')
  })

  it('requests the card for the chosen date and organization only', async () => {
    await open(Promise.resolve(mapPayablesSupplierDetail(payablesSupplierResponse)))

    expect(payablesGateway.supplier).toHaveBeenCalledWith(expect.objectContaining({ integrationId: 7, date: '2026-11-30', organization: 'org-1', search: '', page: 1 }), 'supplier-1', expect.anything())
  })

  it('offers a retry when the card could not be loaded', async () => {
    const view = await open(Promise.reject(new Error('Не удалось подключиться к базе 1С. Попробуйте позже.')))

    expect(text(view.toJSON())).toContain('Не удалось выполнить запрос')
    expect(view.root.findByProps({ role: 'alert' })).toBeDefined()
  })
})
