import { Dialog, DialogContent, DialogFooter } from './dialog'
import './confirm-dialog.css'

export type ConfirmDetail = {
  readonly label: string
  readonly value: string
}

export function ConfirmDialog({ open, title, description, details = [], confirmLabel, cancelLabel = 'Отмена', tone = 'primary', busy = false, onConfirm, onCancel }: {
  open: boolean
  title: string
  description: string
  details?: readonly ConfirmDetail[]
  confirmLabel: string
  cancelLabel?: string
  tone?: 'primary' | 'danger'
  busy?: boolean
  onConfirm: () => void
  onCancel: () => void
}) {
  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onCancel() }}>
      {open && (
        <DialogContent title={title} description={description} role="alertdialog" testId="confirm-dialog">
          {details.length > 0 && (
            <dl className="ui-confirm-details">
              {details.map(({ label, value }) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
            </dl>
          )}
          <DialogFooter>
            <button className="cabinet-button" type="button" onClick={onCancel}>{cancelLabel}</button>
            <button
              className={tone === 'danger' ? 'cabinet-button ui-confirm-danger' : 'cabinet-button cabinet-button-primary'}
              type="button"
              disabled={busy}
              onClick={onConfirm}
            >
              {confirmLabel}
            </button>
          </DialogFooter>
        </DialogContent>
      )}
    </Dialog>
  )
}
