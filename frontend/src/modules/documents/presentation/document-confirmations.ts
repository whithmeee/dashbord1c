import type { ConfirmDetail } from '../../../shared/ui/confirm-dialog'
import type { DocumentDraft } from '../domain/document-draft'
import { kindOf } from '../domain/document-kinds'
import { STOCK_TRANSFER } from '../domain/document-transfer'
import { formatDocumentAmount, formatDocumentDate } from './document-status'

export type ConfirmableAction = 'write' | 'retry' | 'remove'

export type DocumentConfirmation = {
  readonly title: string
  readonly description: string
  readonly confirmLabel: string
  readonly tone: 'primary' | 'danger'
  readonly details: readonly ConfirmDetail[]
}

export function confirmationFor(action: ConfirmableAction, document: DocumentDraft): DocumentConfirmation {
  switch (action) {
    case 'write':
      return writeConfirmation(document)
    case 'retry':
      return {
        title: 'Распознать документ заново?',
        description: 'Данные будут заново прочитаны из файла. Все ваши правки и сделанный выбор записей из 1С будут потеряны.',
        confirmLabel: 'Распознать снова',
        tone: 'danger',
        details: [],
      }
    case 'remove':
      return {
        title: 'Удалить документ?',
        description: document.status === 'written'
          ? 'Из кабинета будет удалена только запись о загрузке. Документ, уже записанный в 1С, там останется.'
          : 'Черновик будет удалён из кабинета. В 1С ничего не записывалось, и ничего не изменится.',
        confirmLabel: 'Удалить',
        tone: 'danger',
        details: [],
      }
  }
}

function writeConfirmation(document: DocumentDraft): DocumentConfirmation {
  const { data } = document
  const kind = kindOf(data)
  const transfer = data.type === STOCK_TRANSFER
  const warnings = document.issues.filter((issue) => issue.level === 'warning').length
  const details: ConfirmDetail[] = [
    { label: 'Вид', value: kind.label },
    { label: 'Документ', value: `№ ${data.number || '—'} от ${formatDocumentDate(data.date)}` },
    ...(!transfer ? [{ label: kind.counterpartyLabel, value: data.counterparty.catalogName ?? data.counterparty.name }] : []),
    { label: kind.organizationLabel, value: data.buyer.catalogName ?? data.buyer.name },
    ...(kind.requiresBasis ? [{ label: 'Исходный документ', value: `№ ${data.baseDocument.number || '—'} от ${formatDocumentDate(data.baseDocument.date)}` }] : []),
    ...(transfer ? [
      { label: 'Склад-отправитель', value: data.transfer?.sourceName || '—' },
      { label: 'Склад-получатель', value: data.transfer?.destinationName || '—' },
    ] : [data.reconciliation
      ? { label: 'Период сверки', value: `${formatDocumentDate(data.reconciliation.from)} — ${formatDocumentDate(data.reconciliation.to)}` }
      : { label: 'Сумма', value: `${formatDocumentAmount(data.total)} ₽` }]),
    ...(warnings > 0 ? [{ label: 'Предупреждения', value: `${warnings}, проверьте их` }] : []),
  ]

  return {
    title: 'Записать документ в 1С?',
    description: 'Документ будет создан в вашей базе 1С непроведённым. После записи изменить его из кабинета нельзя: править и проводить документ нужно будет в 1С.',
    confirmLabel: 'Записать в 1С',
    tone: 'primary',
    details,
  }
}
