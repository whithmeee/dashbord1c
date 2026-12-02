import { api, type ApiClient, type RequestOptions } from '../../../shared/api'
import type { DocumentData, DocumentDraft } from '../domain/document-draft'
import { cashRequest } from '../domain/document-cash'
import { STOCK_TRANSFER, emptyTransfer, transferRequest } from '../domain/document-transfer'
import { mapDocumentDraft, mapDocumentDrafts } from '../domain/document-draft-mapper'
import type { DocumentWriteReview } from '../domain/document-write'
import type { NomenclatureOptions, NomenclatureSpec } from '../domain/nomenclature'
import { mapNomenclatureOptions } from '../domain/nomenclature-mapper'

export interface DocumentGateway {
  list(integrationId: number, options?: RequestOptions): Promise<readonly DocumentDraft[]>
  upload(integrationId: number, file: File, options?: RequestOptions): Promise<DocumentDraft>
  update(id: number, data: DocumentData, options?: RequestOptions): Promise<DocumentDraft>
  retry(id: number, options?: RequestOptions): Promise<DocumentDraft>
  nomenclatureOptions(id: number, options?: RequestOptions): Promise<NomenclatureOptions>
  createNomenclature(id: number, specs: readonly NomenclatureSpec[], options?: RequestOptions): Promise<DocumentDraft>
  createCounterparty(id: number, options?: RequestOptions): Promise<DocumentDraft>
  createContract(id: number, options?: RequestOptions): Promise<DocumentDraft>
  write(id: number, options?: RequestOptions): Promise<DocumentDraft>
  reconcileWrite(id: number, review: DocumentWriteReview, options?: RequestOptions): Promise<DocumentDraft>
  remove(id: number, options?: RequestOptions): Promise<void>
}

export function createHttpDocumentGateway(client: ApiClient): DocumentGateway {
  return {
    async list(integrationId, options = {}) {
      return mapDocumentDrafts(await client.get<unknown>(`/api/documents?integration_id=${integrationId}`, options))
    },
    async upload(integrationId, file, options = {}) {
      const form = new FormData()
      form.set('integration_id', String(integrationId))
      form.set('file', file)
      return mapDocumentDraft(await client.postForm<unknown>('/api/documents', form, options))
    },
    async update(id, data, options = {}) {
      return mapDocumentDraft(await client.patch<unknown>(`/api/documents/${id}`, { data: toRequest(data) }, options))
    },
    async retry(id, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/retry`, undefined, options))
    },
    async nomenclatureOptions(id, options = {}) {
      return mapNomenclatureOptions(await client.get<unknown>(`/api/documents/${id}/nomenclature-options`, options))
    },
    async createNomenclature(id, specs, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/nomenclature`, { items: specs.map(toSpecRequest) }, options))
    },
    async createCounterparty(id, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/counterparty`, undefined, options))
    },
    async createContract(id, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/contract`, undefined, options))
    },
    async write(id, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/write`, undefined, options))
    },
    async reconcileWrite(id, review, options = {}) {
      return mapDocumentDraft(await client.post<unknown>(`/api/documents/${id}/write-review`, {
        attempt_id: review.attemptId,
        outcome: review.outcome,
        ...(review.outcome === 'found' && { record_link: review.recordLink }),
      }, options))
    },
    async remove(id, options = {}) {
      await client.delete(`/api/documents/${id}`, options)
    },
  }
}

function toRequest(data: DocumentData): Record<string, unknown> {
  return {
    type: data.type,
    number: data.number,
    date: data.date,
    total: data.total,
    warehouse_key: data.warehouseKey,
    counterparty: toParty(data.counterparty),
    buyer: toParty(data.buyer),
    vat_total: data.vatTotal,
    ...(data.type === STOCK_TRANSFER ? { transfer: transferRequest(data.transfer ?? emptyTransfer) } : {}),
    ...(data.cash ? { cash: cashRequest(data.cash) } : {}),
    ...(data.reconciliation?.side ? { reconciliation_side: data.reconciliation.side } : {}),
    contract: { chosen_key: data.contract.chosenKey },
    base_document: { number: data.baseDocument.number, date: data.baseDocument.date || null, chosen_key: data.baseDocument.chosenKey },
    items: data.items.map((item) => ({
      name: item.name,
      ...(item.lineType ? { line_type: item.lineType } : {}),
      chosen_key: item.chosenKey,
      quantity: item.quantity,
      price: item.price,
      amount: item.amount,
      before_quantity: item.beforeQuantity,
      before_price: item.beforePrice,
      before_amount: item.beforeAmount,
      vat_rate: item.vatRate,
      unit: item.unit,
      unit_key: item.unitKey,
      warehouse_key: item.warehouseKey,
    })),
  }
}

function toSpecRequest(spec: NomenclatureSpec): Record<string, unknown> {
  return { index: spec.index, kind_key: spec.kindKey, unit_key: spec.unitKey, vat_rate: spec.vatRate }
}

function toParty(party: DocumentData['counterparty']): Record<string, string | null> {
  return { name: party.name, inn: party.inn, kpp: party.kpp, chosen_key: party.chosenKey }
}

export const documentGateway = createHttpDocumentGateway(api)
