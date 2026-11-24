import type { DocumentDraft } from '../domain/document-draft'
import { kindOf } from '../domain/document-kinds'

export function documentTitle(document: DocumentDraft): string {
  return document.data.number ? `${kindOf(document.data).shortLabel} № ${document.data.number}` : document.fileName
}

export function documentStatus(document: DocumentDraft): { label: string; tone: string } {
  if (document.status === 'written') return { label: 'Записан в 1С', tone: 'written' }
  if (document.issues.some((issue) => issue.level === 'error')) return { label: 'Нужны исправления', tone: 'error' }
  if (document.issues.length > 0) return { label: 'Проверьте', tone: 'warning' }
  return { label: 'Готов к записи', tone: 'ready' }
}

export function formatDocumentDate(value: string): string {
  const [year, month, day] = value.split('-')
  return year && month && day ? `${day}.${month}.${year}` : '—'
}

export function formatDocumentAmount(value: number): string {
  return new Intl.NumberFormat('ru-RU', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(value)
}
