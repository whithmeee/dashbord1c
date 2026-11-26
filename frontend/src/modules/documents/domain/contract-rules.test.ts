import { describe, expect, it } from 'vitest'
import { canCreateContract } from './contract-rules'
import { mapDocumentDraft } from './document-draft-mapper'
import { draftResponse } from '../testing/document-draft-fixture'

function data(contract: object, counterparty: object = {}, buyer: object = {}) {
  return mapDocumentDraft({
    ...draftResponse,
    data: {
      ...draftResponse.data,
      contract,
      counterparty: { ...draftResponse.data.counterparty, ...counterparty },
      buyer: { ...draftResponse.data.buyer, ...buyer },
    },
  }).data
}

describe('contract creation rule', () => {
  it('is offered when both parties are in the base and there is no contract', () => {
    expect(canCreateContract(data({ ref_key: null, match: 'missing' }))).toBe(true)
  })

  it('is not offered when the contract exists', () => {
    expect(canCreateContract(data({ ref_key: 'contract-1', match: 'found' }))).toBe(false)
  })

  it('is not offered while the counterparty or the organization is missing from the base', () => {
    expect(canCreateContract(data({ ref_key: null, match: 'missing' }, { ref_key: null, match: 'missing' }))).toBe(false)
    expect(canCreateContract(data({ ref_key: null, match: 'missing' }, {}, { ref_key: null, match: 'missing' }))).toBe(false)
  })
})
