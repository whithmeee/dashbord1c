import type { ReactNode } from 'react'
import { act, create } from 'react-test-renderer'
import { describe, expect, it, vi } from 'vitest'
import { mapDocumentDraft } from '../domain/document-draft-mapper'
import type { DocumentDraft } from '../domain/document-draft'
import { draftResponse } from '../testing/document-draft-fixture'
import { DocumentDraftDialog } from './document-draft-dialog'

vi.mock('../../../shared/ui/dialog', () => ({
  Dialog: ({ children }: { children?: ReactNode }) => <>{children}</>,
  DialogContent: ({ children }: { children?: ReactNode }) => <div>{children}</div>,
  DialogFooter: ({ children }: { children?: ReactNode }) => <div>{children}</div>,
}))
vi.mock('../../../shared/ui/select', () => ({
  Select: ({ value, ariaLabel }: { value: string; ariaLabel: string }) => <button aria-label={ariaLabel}>{value}</button>,
}))

const draft = mapDocumentDraft(draftResponse)

describe('document draft dialog', () => {
  it('opens each draft in preview mode', () => {
    const view = createDialog(draft)
    const tabs = view.root.findAll((node) => node.props.role === 'tab')

    expect(tabs[0].children).toContain('Предпросмотр')
    expect(tabs[0].props['aria-selected']).toBe(true)
    expect(tabs[1].children).toContain('Редактирование')
    expect(tabs[1].props['aria-selected']).toBe(false)
    expect(view.root.findAllByProps({ 'data-testid': 'document-preview' })).toHaveLength(1)
  })

  it('returns to preview when a draft is reopened', () => {
    const view = createDialog(draft)
    const edit = view.root.findAll((node) => node.props.role === 'tab')[0]

    act(() => edit.props.onClick())
    act(() => view.update(<DocumentDraftDialog {...props(undefined)} />))
    act(() => view.update(<DocumentDraftDialog {...props(draft)} />))

    const tabs = view.root.findAll((node) => node.props.role === 'tab')
    expect(tabs[0].props['aria-selected']).toBe(true)
  })
})

function createDialog(document: DocumentDraft | undefined) {
  return create(<DocumentDraftDialog {...props(document)} />)
}

function props(document: DocumentDraft | undefined) {
  return {
    document,
    pending: undefined,
    onClose: () => undefined,
    onUpdate: () => undefined,
    onRetry: () => undefined,
    onLoadNomenclature: () => Promise.resolve({ kinds: [], units: [], vatRates: [], items: [] }),
    onCreateNomenclature: () => undefined,
    onCreateCounterparty: () => undefined,
    onWrite: () => undefined,
    onRemove: () => undefined,
  }
}
