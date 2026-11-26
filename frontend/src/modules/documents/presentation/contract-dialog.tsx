import { FilePlus2 } from 'lucide-react'
import { Dialog, DialogContent, DialogFooter } from '../../../shared/ui/dialog'
import type { DocumentData } from '../domain/document-draft'
import './counterparty-dialog.css'

export function ContractDialog({ open, data, counterpartyLabel, organizationLabel, busy, onCreate, onClose }: {
  open: boolean
  data: DocumentData
  counterpartyLabel: string
  organizationLabel: string
  busy: boolean
  onCreate: () => void
  onClose: () => void
}) {
  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      {open && (
        <DialogContent
          title="Создать договор в 1С"
          description="Договор будет добавлен в справочник договоров контрагентов вашей базы. Если он там уже есть, дубль создан не будет."
          testId="contract-dialog"
        >
          <dl className="counterparty-details">
            <div><dt>{counterpartyLabel}</dt><dd>{data.counterparty.name}</dd></div>
            <div><dt>{organizationLabel}</dt><dd>{data.buyer.name}</dd></div>
            <div><dt>Название</dt><dd>Основной договор</dd></div>
            <div><dt>Валюта</dt><dd>Российский рубль</dd></div>
          </dl>
          <DialogFooter>
            <button className="cabinet-button" type="button" onClick={onClose}>Отмена</button>
            <button className="cabinet-button cabinet-button-primary" type="button" disabled={busy} onClick={() => { onCreate(); onClose() }}>
              <FilePlus2 size={16} />Создать в 1С
            </button>
          </DialogFooter>
        </DialogContent>
      )}
    </Dialog>
  )
}
