import type { DocumentContract, DocumentItem } from './document-draft'
import type { CandidateOption } from './party-candidates'

type ChoosableRecord = Pick<DocumentContract | DocumentItem, 'match' | 'candidates' | 'chosenKey'>

export function needsRecordChoice(record: ChoosableRecord): boolean {
  return record.match === 'ambiguous' && record.candidates.length > 1
}

export function recordOptions(record: ChoosableRecord): readonly CandidateOption[] {
  return record.candidates.map(({ key, name, details }) => ({ value: key, label: details ? `${name} (${details})` : name }))
}

export function withChosenRecord<T extends ChoosableRecord>(record: T, key: string): T {
  return { ...record, chosenKey: key }
}
