import { describe, expect, it } from 'vitest'
import { draftResponse } from '../testing/document-draft-fixture'
import { mapDocumentDraft } from './document-draft-mapper'
import { candidateOptions, needsChoice, withChosen } from './party-candidates'

const duplicates = {
  ...draftResponse.data.counterparty,
  ref_key: null,
  match: 'ambiguous',
  catalog_name: undefined,
  candidates: [
    { key: 'supplier-1', name: 'Ромашка', inn: '7701234567', kpp: '770101001' },
    { key: 'supplier-2', name: 'Ромашка (старая)', inn: '7701234567', kpp: '' },
  ],
}

function ambiguousParty() {
  return mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, counterparty: duplicates } }).data.counterparty
}

describe('party candidates', () => {
  it('asks for a choice when the base holds several records of the party', () => {
    expect(needsChoice(ambiguousParty())).toBe(true)
  })

  it('does not ask when the party is found once', () => {
    const found = mapDocumentDraft(draftResponse).data.counterparty

    expect(needsChoice(found)).toBe(false)
    expect(found.candidates).toEqual([])
  })

  it('labels every candidate with its tax numbers', () => {
    expect(candidateOptions(ambiguousParty())).toEqual([
      { value: 'supplier-1', label: 'Ромашка (ИНН 7701234567, КПП 770101001)' },
      { value: 'supplier-2', label: 'Ромашка (старая) (ИНН 7701234567)' },
    ])
  })

  it('remembers the chosen record', () => {
    expect(withChosen(ambiguousParty(), 'supplier-2').chosenKey).toBe('supplier-2')
  })
})
