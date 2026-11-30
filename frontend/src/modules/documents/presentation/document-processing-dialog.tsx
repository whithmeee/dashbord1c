import { RotateCcw, Trash2 } from 'lucide-react'
import { ConfirmDialog } from '../../../shared/ui/confirm-dialog'
import { Dialog, DialogContent, DialogFooter } from '../../../shared/ui/dialog'
import { useState } from 'react'
import type { DocumentDraft } from '../domain/document-draft'
import { confirmationFor } from './document-confirmations'
import { documentStatus } from './document-status'

export function DocumentProcessingDialog({ document, busy, onClose, onRetry, onRemove }: {
  document: DocumentDraft
  busy: boolean
  onClose: () => void
  onRetry: (id: number) => void
  onRemove: (id: number) => void
}) {
  const [confirmingRemove, setConfirmingRemove] = useState(false)
  const status = documentStatus(document)
  const failed = document.processingStatus === 'failed'
  const confirmation = confirmationFor('remove', document)

  return (
    <>
      <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
        <DialogContent title={document.fileName} description={status.label} testId="document-processing-dialog">
          {document.processingError && <p role={failed ? 'alert' : 'status'}>{document.processingError}</p>}
          {failed && (
            <DialogFooter>
              {document.canRemove !== false && <button className="cabinet-button document-delete" type="button" disabled={busy} onClick={() => setConfirmingRemove(true)}>
                <Trash2 size={16} />Удалить
              </button>}
              <button className="cabinet-button cabinet-button-primary" type="button" disabled={busy} onClick={() => onRetry(document.id)}>
                <RotateCcw size={16} />Повторить обработку
              </button>
            </DialogFooter>
          )}
        </DialogContent>
      </Dialog>
      <ConfirmDialog
        open={confirmingRemove}
        title={confirmation.title}
        description={confirmation.description}
        details={confirmation.details}
        confirmLabel={confirmation.confirmLabel}
        tone={confirmation.tone}
        busy={busy}
        onConfirm={() => onRemove(document.id)}
        onCancel={() => setConfirmingRemove(false)}
      />
    </>
  )
}
