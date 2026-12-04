import { AlertCircle, ExternalLink } from 'lucide-react'
import { Dialog, DialogContent } from '../../../shared/ui/dialog'
import { OneCLink } from '../../../shared/ui/onec-link'
import type { PayablesQuery, PayablesSupplier } from '../domain/payables'
import type { PayablesContract, PayablesDocument, PayablesDocumentStatus } from '../domain/payables-detail'
import { formatDate, formatMoney } from './payables-format'
import { PayablesNotices } from './payables-overview'
import { useSupplierDetail } from './use-supplier-detail'

const statusLabels: Record<PayablesDocumentStatus, string> = {
  overdue: 'Просрочено',
  today: 'Срок на дату отчёта',
  future: 'Предстоит оплатить',
  unconfirmed: 'Срок не подтверждён',
}

export function PayablesSupplierDialog({ query, supplier, onClose }: { query: PayablesQuery; supplier: PayablesSupplier; onClose: () => void }) {
  const { state, retry } = useSupplierDetail(query, supplier.key)

  return (
    <Dialog open onOpenChange={(open) => { if (!open) onClose() }}>
      <DialogContent size="wide" title={supplier.name} description={`Остатки взаиморасчётов на ${formatDate(query.date)}.`} testId="payables-supplier-dialog">
        <dl className="payables-values">
          <div><dt>Долг по данным 1С</dt><dd>{formatMoney(supplier.debt)}</dd></div>
          <div><dt>Выданный аванс</dt><dd>{formatMoney(supplier.advance)}</dd></div>
          <div className="payables-values-total"><dt>К оплате после зачёта</dt><dd>{formatMoney(supplier.due)}</dd></div>
        </dl>
        {supplier.openUrl && <OneCLink className="cabinet-button" href={supplier.openUrl}><ExternalLink size={14} />Поставщик в 1С</OneCLink>}
        {state.status === 'loading' && <p role="status">Загружаем договоры и документы…</p>}
        {state.status === 'error' && (
          <div className="payables-dialog-error" role="alert"><p>{state.message}</p><button className="cabinet-button" type="button" onClick={retry}>Повторить</button></div>
        )}
        {state.status === 'success' && (
          <>
            <PayablesNotices notices={state.detail.notices} />
            {state.detail.contracts.map((contract, index) => <ContractCard key={index} contract={contract} />)}
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}

function ContractCard({ contract }: { contract: PayablesContract }) {
  return (
    <section className="payables-contract">
      <header>
        <div><h3>{contract.contract ?? 'Договор не указан в 1С'}</h3>{contract.organization && <small>{contract.organization}</small>}</div>
        <dl>
          <div><dt>Долг</dt><dd>{formatMoney(contract.debt)}</dd></div>
          <div><dt>Аванс</dt><dd>{formatMoney(contract.advance)}</dd></div>
          <div><dt>К оплате</dt><dd>{formatMoney(contract.due)}</dd></div>
        </dl>
      </header>
      {contract.advanceNote && <p className="payables-contract-note">{contract.advanceNote}</p>}
      {contract.missing && <p className="payables-contract-missing" role="note"><AlertCircle size={16} aria-hidden="true" />{contract.missing}</p>}
      {contract.documents.length > 0 && (
        <ul className="payables-documents">
          {contract.documents.map((document, index) => <DocumentRow key={index} document={document} />)}
        </ul>
      )}
    </section>
  )
}

function DocumentRow({ document }: { document: PayablesDocument }) {
  return (
    <li>
      <span>
        <strong>{document.document}</strong>
        <small>{document.dueDate ? `Срок оплаты ${formatDate(document.dueDate)}` : 'Срок оплаты в 1С не указан'}{document.status && ` · ${statusLabels[document.status]}`}</small>
        {document.paid !== null && document.documentAmount !== null && <small>Сумма документа {formatMoney(document.documentAmount)}, погашено {formatMoney(document.paid)}</small>}
      </span>
      <strong>{formatMoney(document.remaining)}</strong>
      {document.openUrl && <OneCLink href={document.openUrl}>Открыть в 1С</OneCLink>}
    </li>
  )
}
