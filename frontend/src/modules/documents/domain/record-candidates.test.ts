import { describe, expect, it } from 'vitest'
import { draftResponse } from '../testing/document-draft-fixture'
import { mapDocumentDraft } from './document-draft-mapper'
import { needsRecordChoice, recordOptions, withChosenRecord } from './record-candidates'

const itemDuplicates = {
  ...draftResponse.data.items[0],
  ref_key: null,
  match: 'ambiguous',
  candidates: [
    { key: 'item-1', name: 'Болт М8', details: 'арт. B8, код 00001' },
    { key: 'item-2', name: 'Болт М8', details: '' },
  ],
}

const contractDuplicates = {
  ref_key: null,
  match: 'ambiguous',
  candidates: [
    { key: 'contract-1', name: 'Основной', details: '№ 12 от 15.01.2026' },
    { key: 'contract-2', name: 'Основной', details: '№ 13 от 01.03.2026' },
  ],
}

function draft(data: Record<string, unknown>) {
  return mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, ...data } }).data
}

describe('record candidates', () => {
  it('asks for a choice when the base holds several items with the name', () => {
    const [item] = draft({ items: [itemDuplicates] }).items

    expect(needsRecordChoice(item)).toBe(true)
    expect(item.candidates).toHaveLength(2)
  })

  it('asks for a choice when the pair has several contracts', () => {
    expect(needsRecordChoice(draft({ contract: contractDuplicates }).contract)).toBe(true)
  })

  it('does not ask when the item and the contract are found once', () => {
    const found = draft({})

    expect(needsRecordChoice(found.items[0])).toBe(false)
    expect(needsRecordChoice(found.contract)).toBe(false)
    expect(found.contract.candidates).toEqual([])
  })

  it('labels candidates with their details and leaves the name alone without them', () => {
    expect(recordOptions(draft({ items: [itemDuplicates] }).items[0])).toEqual([
      { value: 'item-1', label: 'Болт М8 (арт. B8, код 00001)' },
      { value: 'item-2', label: 'Болт М8' },
    ])
  })

  it('remembers the chosen contract', () => {
    expect(withChosenRecord(draft({ contract: contractDuplicates }).contract, 'contract-2').chosenKey).toBe('contract-2')
  })
})
