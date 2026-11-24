import type { DocumentParty, PartyCandidate } from './document-draft'

export type CandidateOption = {
  readonly value: string
  readonly label: string
}

export function needsChoice(party: DocumentParty): boolean {
  return party.match === 'ambiguous' && party.candidates.length > 1
}

export function candidateOptions(party: DocumentParty): readonly CandidateOption[] {
  return party.candidates.map((candidate) => ({ value: candidate.key, label: candidateLabel(candidate) }))
}

export function withChosen(party: DocumentParty, key: string): DocumentParty {
  return { ...party, chosenKey: key }
}

function candidateLabel(candidate: PartyCandidate): string {
  const details = [candidate.inn && `ИНН ${candidate.inn}`, candidate.kpp && `КПП ${candidate.kpp}`].filter(Boolean).join(', ')

  return details ? `${candidate.name} (${details})` : candidate.name
}
