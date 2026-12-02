export const documentWriteStatuses = ['sending', 'unknown', 'written', 'rejected'] as const
export const documentWriteOperations = ['document', 'counterparty', 'contract', 'nomenclature'] as const

export type DocumentWriteStatus = typeof documentWriteStatuses[number]

export type DocumentWriteAttempt = {
  readonly id: number
  readonly operation: typeof documentWriteOperations[number]
  readonly message: string | null
  readonly canReconcile: boolean
}

export type DocumentWriteReview =
  | { readonly attemptId: number; readonly outcome: 'found'; readonly recordLink: string }
  | { readonly attemptId: number; readonly outcome: 'absent' | 'catalog_checked' }

export function writeBlocksChanges(status?: DocumentWriteStatus): boolean {
  return status === 'sending' || status === 'unknown'
}
