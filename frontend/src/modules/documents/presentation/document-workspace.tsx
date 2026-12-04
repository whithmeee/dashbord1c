import { useRef, useState, type ChangeEvent } from 'react'
import { FilePlus2, LoaderCircle, Upload } from 'lucide-react'
import { Select } from '../../../shared/ui/select'
import type { DocumentData, DocumentDraft } from '../domain/document-draft'
import type { DocumentWriteReview } from '../domain/document-write'
import type { NomenclatureOptions, NomenclatureSpec } from '../domain/nomenclature'
import type { DocumentOperation } from '../application/document-store'
import { DOCUMENT_BATCH_LIMIT, type DocumentUploadEntry } from '../application/document-uploads'
import { DocumentDraftDialog } from './document-draft-dialog'
import { BankStatementImport } from './bank-statement-import'
import { DocumentList } from './document-list'
import { DocumentProcessingDialog } from './document-processing-dialog'
import { isDocumentProcessed } from '../domain/document-processing'

type IntegrationOption = { readonly id: number; readonly name: string }

export function DocumentWorkspace({ initialDocumentId, documents, integrations, integrationId, pending, mutationError, uploads, onIntegrationChange, onUpload, onUpdate, onRetry, onLoadNomenclature, onCreateNomenclature, onCreateCounterparty, onCreateContract, onWrite, onReconcileWrite, onRemove }: {
  initialDocumentId?: number
  documents: readonly DocumentDraft[]
  integrations: readonly IntegrationOption[]
  integrationId: number
  pending: DocumentOperation | undefined
  mutationError?: Error
  onIntegrationChange: (id: number) => void
  uploads?: readonly DocumentUploadEntry[]
  onUpload: (files: readonly File[]) => void
  onUpdate: (id: number, data: DocumentData) => void
  onRetry: (id: number) => void
  onLoadNomenclature: (id: number, signal: AbortSignal) => Promise<NomenclatureOptions>
  onCreateNomenclature: (id: number, specs: readonly NomenclatureSpec[]) => void
  onCreateCounterparty: (id: number) => void
  onCreateContract: (id: number) => void
  onWrite: (id: number) => void
  onReconcileWrite?: (id: number, review: DocumentWriteReview) => void
  onRemove: (id: number) => void
}) {
  const input = useRef<HTMLInputElement>(null)
  const [selectedId, setSelectedId] = useState(initialDocumentId)
  const selected = documents.find((document) => document.id === selectedId)
  const uploading = pending?.kind === 'upload'

  function selectFile(event: ChangeEvent<HTMLInputElement>) {
    const files = Array.from(event.target.files ?? [])
    if (files.length) onUpload(files)
    event.target.value = ''
  }

  return (
    <section className="documents-page" data-testid="documents-page" aria-busy={uploading}>
      <header className="documents-heading">
        <div><span>ОПЕРАТОР ПЕРВИЧКИ</span><h1>Документы</h1><p>Распознаём первичку, сверяем со справочниками и готовим черновик для 1С.</p></div>
        <div className="documents-actions">
          <label>База 1С<Select ariaLabel="База 1С" disabled={uploading} value={String(integrationId)} options={integrations.map((item) => ({ value: String(item.id), label: item.name }))} onValueChange={(value) => onIntegrationChange(Number(value))} /></label>
          <input ref={input} className="documents-file-input" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.txt,.xls,.xlsx,.xml" onChange={selectFile} />
          <button className="cabinet-button cabinet-button-primary" type="button" disabled={pending !== undefined} onClick={() => input.current?.click()}>
            {uploading ? <LoaderCircle className="documents-spinner" size={17} /> : <FilePlus2 size={17} />}{uploading ? 'Загружаем…' : 'Загрузить документы'}
          </button>
          <BankStatementImport key={integrationId} integration={integrationId} />
        </div>
      </header>
      {uploading && <DocumentUploadProgress />}
      {uploads && <DocumentUploadQueue entries={uploads} />}
      <div className="documents-note"><Upload size={20} /><span>До {DOCUMENT_BATCH_LIMIT} файлов за раз. PDF, JPG, PNG, TXT, XLS, XLSX или XML до 10 МБ на файл. Документ попадёт в 1С только после вашей проверки.</span></div>
      {mutationError && (!selected || !isDocumentProcessed(selected)) && <p className="documents-error" role="alert">{mutationError.message}</p>}
      <DocumentList documents={documents} onSelect={setSelectedId} />
      {selected && !isDocumentProcessed(selected) && (
        <DocumentProcessingDialog document={selected} busy={pending !== undefined} onClose={() => setSelectedId(undefined)} onRetry={onRetry} onRemove={(id) => { onRemove(id); setSelectedId(undefined) }} />
      )}
      <DocumentDraftDialog document={selected && isDocumentProcessed(selected) ? selected : undefined} pending={pending} mutationError={mutationError} onClose={() => setSelectedId(undefined)} onUpdate={onUpdate} onRetry={onRetry} onLoadNomenclature={onLoadNomenclature} onCreateNomenclature={onCreateNomenclature} onCreateCounterparty={onCreateCounterparty} onCreateContract={onCreateContract} onWrite={onWrite} onReconcileWrite={onReconcileWrite} onRemove={onRemove} />
    </section>
  )
}

const uploadLabels: Record<DocumentUploadEntry['status'], string> = {
  queued: 'В очереди',
  uploading: 'Загружается',
  uploaded: 'Файл принят',
  failed: 'Ошибка загрузки',
}

function DocumentUploadQueue({ entries }: { entries: readonly DocumentUploadEntry[] }) {
  return (
    <ul className="documents-upload-queue" aria-label="Очередь загрузки" aria-live="polite">
      {entries.map((entry, index) => (
        <li key={index}>
          <strong>{entry.name}</strong>
          <span>{uploadLabels[entry.status]}</span>
          {entry.error && <small className="documents-error">{entry.error}</small>}
        </li>
      ))}
    </ul>
  )
}

function DocumentUploadProgress() {
  return (
    <div className="documents-upload-status" role="status" aria-live="polite">
      <div><LoaderCircle className="documents-spinner" size={20} /><span><strong>Загружаем документ</strong><small>После загрузки файл появится в списке документов.</small></span></div>
      <div className="documents-upload-progress" role="progressbar" aria-label="Загрузка документа" aria-valuetext="Файл загружается"><span /></div>
    </div>
  )
}
