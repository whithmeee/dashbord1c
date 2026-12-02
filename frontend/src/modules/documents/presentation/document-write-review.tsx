import { useState } from 'react'
import type { DocumentWriteAttempt, DocumentWriteReview } from '../domain/document-write'
import './document-write-review.css'

const catalogs = {
  counterparty: 'контрагентов',
  contract: 'договоров',
  nomenclature: 'номенклатуры',
}

export function DocumentWriteReviewPanel({ attempt, busy, onReview }: {
  attempt: DocumentWriteAttempt
  busy: boolean
  onReview?: (review: DocumentWriteReview) => void
}) {
  const [recordLink, setRecordLink] = useState('')
  const [checked, setChecked] = useState(false)
  const { operation } = attempt
  const canReview = attempt.canReconcile && onReview

  return (
    <section className="document-write-review" aria-label="Сверка записи в 1С">
      <strong>Сверка записи в 1С</strong>
      {operation === 'document'
        ? <p>Откройте исходную базу 1С и найдите документ по виду, дате, номеру и сумме. Проверьте непроведённые документы.</p>
        : <p>Проверьте все затронутые позиции в справочнике {catalogs[operation]}. Часть из них могла сохраниться.</p>}
      {!canReview && <p>Завершить сверку может автор черновика или владелец кабинета с доступом к нему.</p>}
      {canReview && (
        <fieldset disabled={busy}>
          {operation === 'document' && (
            <div className="document-write-review-found">
              <label>
                Ссылка на найденный документ
                <input value={recordLink} maxLength={2048} onChange={(event) => setRecordLink(event.target.value)} />
              </label>
              <button className="cabinet-button" type="button" disabled={!recordLink.trim()}
                onClick={() => onReview({ attemptId: attempt.id, outcome: 'found', recordLink: recordLink.trim() })}>
                Привязать документ
              </button>
            </div>
          )}
          <label className="document-write-review-confirm">
            <input type="checkbox" checked={checked} onChange={(event) => setChecked(event.target.checked)} />
            {operation === 'document' ? 'Проверил в 1С, документа нет' : 'Проверил все позиции в 1С'}
          </label>
          <button className="cabinet-button" type="button" disabled={!checked || (operation === 'document' && !!recordLink.trim())}
            onClick={() => onReview({ attemptId: attempt.id, outcome: operation === 'document' ? 'absent' : 'catalog_checked' })}>
            {operation === 'document' ? 'Разрешить повторную запись' : 'Завершить сверку справочника'}
          </button>
        </fieldset>
      )}
    </section>
  )
}
