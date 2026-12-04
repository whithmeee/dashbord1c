import { useEffect, useMemo, useState, useSyncExternalStore, type ReactNode } from 'react'
import { AlertCircle, FileStack, LoaderCircle, RotateCcw } from 'lucide-react'
import { describeError } from '../../../shared/api'
import { integrationOptionsStore } from '../../integrations/integrations-runtime'
import { documentStore } from '../documents-runtime'
import { isDocumentProcessing } from '../domain/document-processing'
import { DocumentWorkspace } from './document-workspace'
import './documents.css'
import './document-upload-progress.css'
import './documents-responsive.css'

export function DocumentsPage({ target }: { target?: { integrationId: number; documentId: number } } = {}) {
  const integrations = useSyncExternalStore(integrationOptionsStore.subscribe, integrationOptionsStore.getSnapshot, integrationOptionsStore.getSnapshot)
  const documents = useSyncExternalStore(documentStore.subscribe, documentStore.getSnapshot, documentStore.getSnapshot)
  const [integrationId, setIntegrationId] = useState<number>()

  useEffect(() => { void integrationOptionsStore.load() }, [])
  const active = useMemo(
    () => integrations.status === 'success' ? integrations.items.filter((item) => item.isActive) : [],
    [integrations],
  )

  useEffect(() => {
    if (integrationId === undefined && active[0]) {
      setIntegrationId(active.find(({ id }) => id === target?.integrationId)?.id ?? active[0].id)
    }
  }, [active, integrationId, target])

  useEffect(() => {
    if (integrationId !== undefined) void documentStore.load(integrationId)
  }, [integrationId])

  const hasPendingDocuments = documents.status === 'success'
    && documents.integrationId === integrationId
    && documents.items.some((document) => isDocumentProcessing(document) || document.writeStatus === 'sending')

  useEffect(() => {
    if (!hasPendingDocuments) return
    const controller = new AbortController()
    let timer: ReturnType<typeof setTimeout>
    async function refresh() {
      await documentStore.refresh(controller.signal)
      if (!controller.signal.aborted) timer = setTimeout(() => void refresh(), 3000)
    }
    timer = setTimeout(() => void refresh(), 3000)
    return () => {
      controller.abort()
      clearTimeout(timer)
    }
  }, [hasPendingDocuments, integrationId])

  if (integrations.status === 'error') return <PageState icon={<AlertCircle />} title="Не удалось загрузить базы 1С" text={describeError(integrations.error)} retry={() => void integrationOptionsStore.retry()} />
  if (integrations.status !== 'success') return <PageState icon={<LoaderCircle className="documents-spinner" />} title="Загружаем базы 1С" text="Получаем доступные подключения." />
  if (active.length === 0) return <PageState icon={<FileStack />} title="Нет активных баз 1С" text="Подключите базу перед загрузкой документов." />
  if (documents.status === 'error') return <PageState icon={<AlertCircle />} title="Документы не загружены" text={describeError(documents.error)} retry={() => void documentStore.load(documents.integrationId)} />
  if (documents.status !== 'success' || integrationId === undefined || documents.integrationId !== integrationId) return <PageState icon={<LoaderCircle className="documents-spinner" />} title="Загружаем документы" text="Получаем ваши черновики." />

  return (
    <DocumentWorkspace
      key={integrationId}
      initialDocumentId={integrationId === target?.integrationId ? target.documentId : undefined}
      documents={documents.items}
      integrations={active}
      integrationId={integrationId}
      pending={documents.pending}
      mutationError={documents.mutationError}
      onIntegrationChange={setIntegrationId}
      uploads={documents.uploads}
      onUpload={(files) => void documentStore.uploadBatch(integrationId, files)}
      onUpdate={(id, data) => void documentStore.update(id, data)}
      onRetry={(id) => void documentStore.retry(id)}
      onLoadNomenclature={documentStore.loadNomenclatureOptions}
      onCreateNomenclature={(id, specs) => void documentStore.createNomenclature(id, specs)}
      onCreateCounterparty={(id) => void documentStore.createCounterparty(id)}
      onCreateContract={(id) => void documentStore.createContract(id)}
      onWrite={(id) => void documentStore.write(id)}
      onReconcileWrite={(id, review) => void documentStore.reconcileWrite(id, review)}
      onRemove={(id) => void documentStore.remove(id)}
    />
  )
}

function PageState({ icon, title, text, retry }: { icon: ReactNode; title: string; text: string; retry?: () => void }) {
  return (
    <section className="documents-state" data-testid="documents-state">
      {icon}<h2>{title}</h2><p>{text}</p>
      {retry && <button className="cabinet-button cabinet-button-primary" type="button" onClick={retry}><RotateCcw size={16} />Повторить</button>}
    </section>
  )
}
