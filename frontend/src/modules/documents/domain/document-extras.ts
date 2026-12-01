import { readDocumentCash } from './document-cash'
import { readReconciliation } from './document-reconciliation'
import { readDocumentTransfer } from './document-transfer'

export function readDocumentExtras(source: Record<string, unknown>) {
  return {
    ...(source.transfer == null ? {} : { transfer: readDocumentTransfer(source.transfer) }),
    ...(source.cash == null ? {} : { cash: readDocumentCash(source.cash) }),
    ...(source.reconciliation == null ? {} : { reconciliation: readReconciliation(source.reconciliation) }),
  }
}
