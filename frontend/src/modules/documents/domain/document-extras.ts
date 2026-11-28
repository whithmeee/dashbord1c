import { readDocumentCash } from './document-cash'
import { readReconciliation } from './document-reconciliation'

export function readDocumentExtras(source: Record<string, unknown>) {
  return {
    ...(source.cash == null ? {} : { cash: readDocumentCash(source.cash) }),
    ...(source.reconciliation == null ? {} : { reconciliation: readReconciliation(source.reconciliation) }),
  }
}
