import { useEffect, useState } from 'react'
import { AlertTriangle, CheckCircle2, FilePlus2, PackagePlus, RotateCcw, Send, Trash2, UserPlus } from 'lucide-react'
import './document-dialog.css'
import { ConfirmDialog } from '../../../shared/ui/confirm-dialog'
import { Dialog, DialogContent, DialogFooter } from '../../../shared/ui/dialog'
import type { DocumentData, DocumentDraft } from '../domain/document-draft'
import { writeBlocksChanges, type DocumentWriteReview } from '../domain/document-write'
import { DocumentWriteReviewPanel } from './document-write-review'
import type { DocumentOperation } from '../application/document-store'
import type { NomenclatureOptions, NomenclatureSpec } from '../domain/nomenclature'
import { canCreateCounterparty } from '../domain/counterparty-rules'
import { canCreateContract } from '../domain/contract-rules'
import { kindOf } from '../domain/document-kinds'
import { STOCK_TRANSFER } from '../domain/document-transfer'
import { ContractDialog } from './contract-dialog'
import { CounterpartyDialog } from './counterparty-dialog'
import { confirmationFor, type ConfirmableAction } from './document-confirmations'
import { DocumentEditor } from './document-editor'
import { DocumentPreview } from './document-preview'
import { NomenclatureDialog } from './nomenclature-dialog'
import { documentStatus, documentTitle } from './document-status'

export function DocumentDraftDialog({ document, pending, onClose, onUpdate, onRetry, onLoadNomenclature, onCreateNomenclature, onCreateCounterparty, onCreateContract, onWrite, onReconcileWrite, onRemove, mutationError }: {
  document: DocumentDraft | undefined
  pending: DocumentOperation | undefined
  mutationError?: Error
  onClose: () => void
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
  const [creatingNomenclature, setCreatingNomenclature] = useState(false)
  const [creatingCounterparty, setCreatingCounterparty] = useState(false)
  const [creatingContract, setCreatingContract] = useState(false)
  const [view, setView] = useState<'edit' | 'preview'>('preview')
  const [asked, setAsked] = useState<{ readonly id: number; readonly action: ConfirmableAction }>()
  const busy = document !== undefined && pending?.id === document.id
  const locked = writeBlocksChanges(document?.writeStatus)
  const editingDisabled = busy || locked
  const missingIndexes = document?.data.items.flatMap((item, index) => item.match === 'missing' && item.name !== '' ? [index] : []) ?? []
  const transfer = document?.data.type === STOCK_TRANSFER
  const missingItems = missingIndexes.length
  const status = document ? documentStatus(document) : undefined

  const confirming = !locked && document && asked?.id === document.id ? asked.action : undefined
  const confirmation = document && confirming ? confirmationFor(confirming, document) : undefined

  useEffect(() => setView('preview'), [document?.id])

  function ask(action: ConfirmableAction) {
    if (document) setAsked({ id: document.id, action })
  }

  function confirm() {
    if (!document || !confirming) return
    setAsked(undefined)
    if (confirming === 'write') onWrite(document.id)
    if (confirming === 'retry') onRetry(document.id)
    if (confirming === 'remove') {
      onRemove(document.id)
      onClose()
    }
  }

  return (
    <Dialog open={document !== undefined} onOpenChange={(open) => { if (!open) onClose() }}>
      {document && status && (
        <DialogContent size="wide" title={documentTitle(document)} description="Проверьте распознанные данные перед записью непроведённого документа в 1С." testId="document-dialog">
          <div className="document-dialog-status">
            <span className={`documents-status documents-status-${status.tone}`}>{status.label}</span>
            <span>{document.fileName}</span>
          </div>
          {mutationError && <p className="documents-error" role="alert">{mutationError.message}</p>}
          {document.writeStatus === 'sending' && <p role="status">Операция уже отправляется в 1С. Статус обновится автоматически.</p>}
          {document.writeAttempt?.message && <p role="status">{document.writeAttempt.message}</p>}
          {document.writeStatus === 'unknown' && document.writeAttempt && (
            <DocumentWriteReviewPanel
              key={document.writeAttempt.id}
              attempt={document.writeAttempt}
              busy={busy}
              onReview={onReconcileWrite ? (review) => onReconcileWrite(document.id, review) : undefined}
            />
          )}
          {document.issues.length > 0 && (
            <div className="document-issues">
              {document.issues.map((issue, index) => (
                <div className={`document-issue document-issue-${issue.level}`} key={`${issue.field}-${index}`}>
                  {issue.level === 'error' ? <AlertTriangle size={18} /> : <CheckCircle2 size={18} />}
                  <span>{issue.message}</span>
                </div>
              ))}
            </div>
          )}
          {document.status === 'draft' ? (
            <>
              <div className="document-view-switch" role="tablist" aria-label="Режим документа">
                <button type="button" role="tab" aria-selected={view === 'preview'} className={view === 'preview' ? 'active' : ''} onClick={() => setView('preview')}>Предпросмотр</button>
                <button type="button" role="tab" aria-selected={view === 'edit'} className={view === 'edit' ? 'active' : ''} onClick={() => setView('edit')}>Редактирование</button>
              </div>
              {view === 'preview' && <DocumentPreview data={document.data} />}
              <div hidden={view !== 'edit'}>
                <DocumentEditor data={document.data} disabled={editingDisabled} profile={document.profile} onSave={(data) => onUpdate(document.id, data)} />
              </div>
            </>
          ) : (
            <>
              <div className="document-written"><CheckCircle2 size={20} />Документ записан в 1С{document.onecNumber ? ` под номером ${document.onecNumber}` : ''}.</div>
              <DocumentPreview data={document.data} />
            </>
          )}
          <DialogFooter>
            {document.status === 'draft' && !transfer && canCreateCounterparty(document.data.counterparty) && (
              <button className="cabinet-button" type="button" disabled={editingDisabled} onClick={() => setCreatingCounterparty(true)}><UserPlus size={16} />Создать контрагента</button>
            )}
            {document.status === 'draft' && !transfer && canCreateContract(document.data) && (
              <button className="cabinet-button" type="button" disabled={editingDisabled} onClick={() => setCreatingContract(true)}><FilePlus2 size={16} />Создать договор</button>
            )}
            {document.status === 'draft' && missingItems > 0 && (
              <button className="cabinet-button" type="button" disabled={editingDisabled} onClick={() => setCreatingNomenclature(true)}><PackagePlus size={16} />Создать номенклатуру ({missingItems})</button>
            )}
            {document.status === 'draft' && (
              <button className="cabinet-button" type="button" disabled={editingDisabled} onClick={() => ask('retry')}><RotateCcw size={16} />Распознать снова</button>
            )}
            {document.canRemove !== false && <button className="cabinet-button document-delete" type="button" disabled={editingDisabled} onClick={() => ask('remove')}><Trash2 size={16} />Удалить</button>}
            {document.status === 'draft' && (
              <button className="cabinet-button cabinet-button-primary" type="button" disabled={!document.ready || editingDisabled} onClick={() => ask('write')}><Send size={16} />Записать в 1С</button>
            )}
          </DialogFooter>
        </DialogContent>
      )}
      <ConfirmDialog
        open={confirmation !== undefined}
        title={confirmation?.title ?? ''}
        description={confirmation?.description ?? ''}
        details={confirmation?.details}
        confirmLabel={confirmation?.confirmLabel ?? ''}
        tone={confirmation?.tone}
        busy={editingDisabled}
        onConfirm={confirm}
        onCancel={() => setAsked(undefined)}
      />
      {document && (
        <CounterpartyDialog
          open={creatingCounterparty && !locked}
          party={document.data.counterparty}
          busy={busy}
          onCreate={() => onCreateCounterparty(document.id)}
          onClose={() => setCreatingCounterparty(false)}
        />
      )}
      {document && (
        <ContractDialog
          open={creatingContract && !locked}
          data={document.data}
          counterpartyLabel={kindOf(document.data).counterpartyLabel}
          organizationLabel={kindOf(document.data).organizationLabel}
          busy={busy}
          onCreate={() => onCreateContract(document.id)}
          onClose={() => setCreatingContract(false)}
        />
      )}
      {document && (
        <NomenclatureDialog
          documentId={document.id}
          open={creatingNomenclature && !locked}
          missing={missingIndexes}
          busy={busy}
          load={onLoadNomenclature}
          onCreate={(specs) => onCreateNomenclature(document.id, specs)}
          onClose={() => setCreatingNomenclature(false)}
        />
      )}
    </Dialog>
  )
}
