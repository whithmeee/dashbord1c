import type { ReactNode } from 'react'
import { act, create, type ReactTestInstance } from 'react-test-renderer'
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

describe('document draft dialog confirmations', () => {
  it('blocks another write while an uncertain attempt waits for review', () => {
    const onWrite = vi.fn()
    const onReconcileWrite = vi.fn()
    const awaitingReview = { ...draft, ready: false, writeStatus: 'unknown' as const, writeAttempt: {
      id: 8, operation: 'document' as const, message: 'Запись могла сохраниться.', canReconcile: true,
    } }
    const view = create(<DocumentDraftDialog {...props(awaitingReview, { onWrite })} onReconcileWrite={onReconcileWrite} />)

    expect(button(view, 'Записать в 1С').props.disabled).toBe(true)
    expect(button(view, 'Разрешить повторную запись').props.disabled).toBe(true)
    expect(textOf(view.root)).toContain('Запись могла сохраниться.')
    act(() => view.root.findAllByType('input').find((input) => input.props.type === 'checkbox')?.props.onChange({ target: { checked: true } }))
    act(() => button(view, 'Разрешить повторную запись').props.onClick())

    expect(onWrite).not.toHaveBeenCalled()
    expect(onReconcileWrite).toHaveBeenCalledExactlyOnceWith(12, { attemptId: 8, outcome: 'absent' })
  })

  it('does not write the document until the user confirms', () => {
    const calls = { onWrite: vi.fn() }
    const view = create(<DocumentDraftDialog {...props(draft, calls)} />)

    act(() => button(view, 'Записать в 1С').props.onClick())

    expect(calls.onWrite).not.toHaveBeenCalled()
        expect(textOf(view.root)).toContain('Предупреждения')

    act(() => confirmButton(view, 'Записать в 1С').props.onClick())

    expect(calls.onWrite).toHaveBeenCalledExactlyOnceWith(12)
    expect(textOf(view.root)).not.toContain('Предупреждения')
  })

  it('drops the write when the user cancels', () => {
    const calls = { onWrite: vi.fn() }
    const view = create(<DocumentDraftDialog {...props(draft, calls)} />)

    act(() => button(view, 'Записать в 1С').props.onClick())
    act(() => button(view, 'Отмена').props.onClick())

    expect(calls.onWrite).not.toHaveBeenCalled()
    expect(textOf(view.root)).not.toContain('Предупреждения')
  })

  it('asks before re-recognizing and before removing the document', () => {
    const calls = { onRetry: vi.fn(), onRemove: vi.fn(), onClose: vi.fn() }
    const view = create(<DocumentDraftDialog {...props(draft, calls)} />)

    act(() => button(view, 'Распознать снова').props.onClick())
    expect(calls.onRetry).not.toHaveBeenCalled()
    act(() => confirmButton(view, 'Распознать снова').props.onClick())
    expect(calls.onRetry).toHaveBeenCalledExactlyOnceWith(12)

    act(() => button(view, 'Удалить').props.onClick())
    expect(calls.onRemove).not.toHaveBeenCalled()
    act(() => confirmButton(view, 'Удалить').props.onClick())
    expect(calls.onRemove).toHaveBeenCalledExactlyOnceWith(12)
    expect(calls.onClose).toHaveBeenCalledOnce()
  })
})

describe('document draft dialog contract creation', () => {
  const withoutContract = mapDocumentDraft({ ...draftResponse, data: { ...draftResponse.data, contract: { ref_key: null, match: 'missing' } } })

  it('offers to create the missing contract and sends the request after confirmation', () => {
    const calls = { onCreateContract: vi.fn() }
    const view = create(<DocumentDraftDialog {...props(withoutContract, calls)} />)

    act(() => button(view, 'Создать договор').props.onClick())
    expect(calls.onCreateContract).not.toHaveBeenCalled()

    act(() => confirmButton(view, 'Создать в 1С').props.onClick())

    expect(calls.onCreateContract).toHaveBeenCalledExactlyOnceWith(12)
  })

  it('does not offer the button when the contract exists', () => {
    expect(buttons(createDialog(draft), 'Создать договор')).toHaveLength(0)
  })
})

function createDialog(document: DocumentDraft | undefined) {
  return create(<DocumentDraftDialog {...props(document)} />)
}

type View = ReturnType<typeof create>

function textOf(node: ReactTestInstance | string): string {
  return typeof node === 'string' ? node : node.children.map(textOf).join('')
}

function buttons(view: View, label: string) {
  return view.root.findAll((node) => node.type === 'button' && textOf(node).includes(label))
}

function button(view: View, label: string) {
  return buttons(view, label)[0]
}

function confirmButton(view: View, label: string) {
  return buttons(view, label).at(-1)!
}

function props(document: DocumentDraft | undefined, calls: Partial<Record<'onWrite' | 'onRetry' | 'onRemove' | 'onClose' | 'onCreateContract', () => void>> = {}) {
  return {
    document,
    pending: undefined,
    onClose: () => undefined,
    onUpdate: () => undefined,
    onRetry: () => undefined,
    onLoadNomenclature: () => Promise.resolve({ kinds: [], units: [], vatRates: [], items: [] }),
    onCreateNomenclature: () => undefined,
    onCreateCounterparty: () => undefined,
    onCreateContract: () => undefined,
    onWrite: () => undefined,
    onRemove: () => undefined,
    ...calls,
  }
}
