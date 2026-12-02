import type { DocumentCash } from './document-cash'
import type { DocumentReconciliation } from './document-reconciliation'
import type { DocumentTransfer } from './document-transfer'
import type { DocumentWriteAttempt, DocumentWriteStatus } from './document-write'

export type DocumentStatus = 'draft' | 'written'
export type DocumentProcessingStatus = 'queued' | 'processing' | 'retry_wait' | 'completed' | 'failed'
export type DocumentType = string
export type DocumentMatch = 'found' | 'matched' | 'missing' | 'ambiguous'
export type ContractMatch = DocumentMatch | 'mismatch' | 'unavailable'
export type DocumentIssueLevel = 'error' | 'warning'
export type WarehouseMode = 'none' | 'items' | 'header'
export type DocumentLineType = 'goods' | 'services'

export type PartyCandidate = {
  readonly key: string
  readonly name: string
  readonly inn: string
  readonly kpp: string
}

export type RecordCandidate = {
  readonly key: string
  readonly name: string
  readonly details: string
}

export type DocumentParty = {
  readonly name: string
  readonly inn: string
  readonly kpp: string
  readonly refKey: string | null
  readonly catalogName: string | null
  readonly chosenKey: string | null
  readonly candidates: readonly PartyCandidate[]
  readonly match: DocumentMatch
}

export type DocumentContract = {
  readonly number: string
  readonly date: string
  readonly catalogName?: string | null
  readonly refKey: string | null
  readonly chosenKey: string | null
  readonly candidates: readonly RecordCandidate[]
  readonly match: ContractMatch
}

export type DocumentItem = {
  readonly name: string
  readonly lineType?: DocumentLineType | null
  readonly quantity: number
  readonly price: number
  readonly amount: number
  readonly beforeQuantity: number
  readonly beforePrice: number
  readonly beforeAmount: number
  readonly vatRate: string
  readonly unit: string
  readonly unitKey: string | null
  readonly unitName: string | null
  readonly catalogUnitKey: string | null
  readonly unitChoices: readonly UnitChoice[] | null
  readonly warehouseKey: string | null
  readonly warehouseName: string | null
  readonly refKey: string | null
  readonly chosenKey: string | null
  readonly candidates: readonly RecordCandidate[]
  readonly match: DocumentMatch
}

export type UnitMode = 'edit' | 'view' | 'none'

export type UnitChoice = {
  readonly key: string
  readonly name: string
}

export type WarehouseChoice = {
  readonly key: string
  readonly name: string
}

export type DocumentKind = {
  readonly key: string
  readonly label: string
  readonly shortLabel: string
  readonly direction: 'purchase' | 'sale'
  readonly itemsPart: string | null
  readonly counterpartyLabel: string
  readonly organizationLabel: string
  readonly usesUnits: boolean
  readonly usesWarehouse: boolean
  readonly hasItems: boolean
  readonly mixedItems?: boolean
  readonly correction: boolean
  readonly requiresBasis: boolean
  readonly vatTotal: boolean
}

export type DocumentBaseDocument = {
  readonly number: string
  readonly date: string
  readonly refKey: string | null
  readonly chosenKey: string | null
  readonly candidates: readonly RecordCandidate[]
  readonly match: DocumentMatch
}

export type DocumentData = {
  readonly cash?: DocumentCash
  readonly reconciliation?: DocumentReconciliation
  readonly transfer?: DocumentTransfer
  readonly type: DocumentType
  readonly kinds: readonly DocumentKind[]
  readonly number: string
  readonly date: string
  readonly counterparty: DocumentParty
  readonly buyer: DocumentParty
  readonly contract: DocumentContract
  readonly baseDocument: DocumentBaseDocument
  readonly vatTotal: number
  readonly items: readonly DocumentItem[]
  readonly units: readonly UnitChoice[]
  readonly unitMode: UnitMode
  readonly warehouses: readonly WarehouseChoice[]
  readonly warehouseMode: WarehouseMode
  readonly warehouseKey: string | null
  readonly warehouseName: string | null
  readonly total: number
}

export type DocumentIssue = {
  readonly level: DocumentIssueLevel
  readonly field: string
  readonly message: string
}

export type DocumentDraft = {
  readonly id: number
  readonly integrationId: number
  readonly fileName: string
  readonly canRemove?: boolean
  readonly profile: string
  readonly status: DocumentStatus
  readonly processingStatus?: DocumentProcessingStatus
  readonly processingError?: string | null
  readonly writeStatus?: DocumentWriteStatus
  readonly writeAttempt?: DocumentWriteAttempt
  readonly ready: boolean
  readonly data: DocumentData
  readonly issues: readonly DocumentIssue[]
  readonly onecNumber: string | null
  readonly writtenAt: string | null
  readonly createdAt: string
}
