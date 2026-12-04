import type { ApiError } from '../../../shared/api'
import type { DocumentDraft } from '../domain/document-draft'
import type { DocumentState } from './document-store'

export const DOCUMENT_BATCH_LIMIT = 10

export type DocumentUploadEntry = {
  readonly name: string
  readonly status: 'queued' | 'uploading' | 'uploaded' | 'failed'
  readonly error?: string
}

type LoadedDocuments = Extract<DocumentState, { status: 'success' }>

export async function processDocumentUploads(
  files: readonly File[],
  initial: LoadedDocuments,
  signal: AbortSignal,
  upload: (file: File) => Promise<DocumentDraft>,
  publish: (state: LoadedDocuments) => void,
): Promise<void> {
  const entries: DocumentUploadEntry[] = files.map(({ name }) => ({ name, status: 'queued' }))
  let items = initial.items

  function update(pending: LoadedDocuments['pending']): void {
    publish({ ...initial, items, pending, mutationError: undefined, uploads: [...entries] })
  }

  for (const [index, file] of files.entries()) {
    if (signal.aborted) return
    entries[index] = { name: file.name, status: 'uploading' }
    update({ kind: 'upload' })
    try {
      const item = await upload(file)
      if (signal.aborted) return
      items = [item, ...items.filter(({ id }) => id !== item.id)]
      entries[index] = { name: file.name, status: 'uploaded' }
    } catch (error) {
      if (signal.aborted) return
      const status = (error as ApiError | undefined)?.status
      if (status === 401) throw error
      if (status === 429) {
        for (const [position, next] of files.entries()) {
          if (position >= index) entries[position] = { name: next.name, status: 'failed', error: 'Достигнут лимит загрузки. Попробуйте позже.' }
        }
        break
      }
      entries[index] = { name: file.name, status: 'failed', error: error instanceof Error ? error.message : 'Не удалось загрузить файл.' }
    }
  }

  if (!signal.aborted) update(undefined)
}
