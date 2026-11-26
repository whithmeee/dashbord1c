import type { DocumentData } from './document-draft'

export function canCreateContract(data: DocumentData): boolean {
  return data.contract.match === 'missing' && data.counterparty.refKey !== null && data.buyer.refKey !== null
}
