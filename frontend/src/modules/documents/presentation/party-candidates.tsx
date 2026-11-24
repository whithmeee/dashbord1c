import { Select } from '../../../shared/ui/select'
import type { DocumentParty } from '../domain/document-draft'
import { candidateOptions } from '../domain/party-candidates'

export function PartyCandidates({ party, onChoose }: {
  party: DocumentParty
  onChoose: (key: string) => void
}) {
  return (
    <div className="document-editor-candidates" role="group" aria-label="Найдено несколько записей в 1С">
      <span>В 1С найдено несколько записей с такими данными. Выберите нужную, документ сохранится сразу.</span>
      <Select
        ariaLabel="Выбрать запись из 1С"
        value={party.chosenKey ?? ''}
        placeholder="Выберите запись"
        options={candidateOptions(party)}
        onValueChange={onChoose}
      />
    </div>
  )
}
