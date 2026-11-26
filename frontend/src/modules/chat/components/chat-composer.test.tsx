import { act, create } from 'react-test-renderer'
import { expect, it, vi } from 'vitest'
import { ApiError } from '../../../shared/api'
import { ChatComposer } from './chat-composer'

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
