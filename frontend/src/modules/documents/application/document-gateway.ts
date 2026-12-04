import type { RequestOptions } from '../../../shared/api'
import type { DocumentData, DocumentDraft } from '../domain/document-draft'
import type { DocumentWriteReview } from '../domain/document-write'
import type { NomenclatureOptions, NomenclatureSpec } from '../domain/nomenclature'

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
