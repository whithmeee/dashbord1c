import { act, create } from 'react-test-renderer'
import { expect, it, vi } from 'vitest'
import { ApiError } from '../../../shared/api'
import { ChatComposer } from './chat-composer'

it('fills an editable question without sending it', () => {
  const changeDraft = vi.fn()
  const submit = vi.fn()
  const renderer = create(<ChatComposer
    draft=""
    showPrompts
    isSendDisabled
    isSending={false}
    onRefresh={vi.fn()}
    onCheckStatus={vi.fn()}
    onDraftChange={changeDraft}
    onKeyDown={vi.fn()}
    onSubmit={submit}
  />)

  const prompt = renderer.root.findAllByType('button').find((button) => button.children.includes('Кому мы должны'))
  expect(prompt?.props.type).toBe('button')
  act(() => prompt?.props.onClick())

  expect(changeDraft).toHaveBeenCalledWith('Кому и сколько мы должны на сегодня?')
  expect(submit).not.toHaveBeenCalled()
  act(() => renderer.unmount())
})

it('lets the user repeat a failed send without submitting the current draft', () => {
  const onRetry = vi.fn()
  const onSubmit = vi.fn()
  const renderer = create(<ChatComposer
    draft="Другой вопрос"
    isSendDisabled={false}
    isSending={false}
    sendError={ApiError.network(new Error('Connection lost'))}
    operationStatus="unknown"
    onRefresh={vi.fn()}
    onCheckStatus={vi.fn()}
    onRetry={onRetry}
    onDraftChange={vi.fn()}
    onKeyDown={vi.fn()}
    onSubmit={onSubmit}
  />)

  const retry = renderer.root.findAllByType('button').find((button) => button.children.includes('Повторить'))
  expect(retry?.props.type).toBe('button')
  act(() => retry?.props.onClick())

  expect(onRetry).toHaveBeenCalledOnce()
  expect(onSubmit).not.toHaveBeenCalled()
  act(() => renderer.unmount())
})
