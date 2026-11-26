import { ApiError } from '../../../shared/api'
import type { ChatGateway } from '../adapters/http/http-chat-gateway'
import type { SendMessageInput } from '../domain/chat'
import type { ChatStreamEvent } from '../domain/chat-stream'
import { getChatIntegrationId, getSelectedSendFailure, isUnauthorized, normalizeError, sendFailure } from './chat-send-failure'
import type { ChatSendAttempt, ChatState } from './chat-state'

type SendingContext = {
  getState(): ChatState
  publish(state: ChatState): void
  current(revision: number): boolean
  revision(): number
  reset(): void
  session: { expireSession(): void }
  loadMessages(id: number, silent?: boolean): Promise<boolean>
  messageError(): Error
}

export function createChatSending(gateway: ChatGateway, context: SendingContext) {
  let request: Promise<void> | undefined
  let controller: AbortController | undefined
  let statusRequest: Promise<void> | undefined
  let statusController: AbortController | undefined

  function sendMessage(input: SendMessageInput): Promise<void> {
    const state = context.getState()
    const chatId = state.selectedChatId
    const content = input.content.trim()
    if (chatId === undefined || !content) return Promise.resolve()
    return startAttempt({ chatId, content, integrationId: getChatIntegrationId(state, chatId), requestId: createRequestId() })
  }

  function retryMessage(): Promise<void> {
    const failure = getSelectedSendFailure(context.getState())
    if (!failure?.retry) return Promise.resolve()
    if (failure.retry === 'replay') return startAttempt(failure.attempt, true)

    return startAttempt({ ...failure.attempt, requestId: createRequestId() })
  }

  function startAttempt(attempt: ChatSendAttempt, replaying = false): Promise<void> {
    if (request) return request
    cancelStatusCheck()
    const { chatId, content, requestId } = attempt
    const operationRevision = context.revision()
    const activeController = new AbortController()
    controller = activeController
    const isCurrent = () => context.current(operationRevision) && context.getState().selectedChatId === chatId
    const loaded = context.getState().messages
    context.publish({ ...context.getState(), sending: {
      status: 'sending',
      requestId,
      content,
      baseline: loaded.status === 'success' ? loaded.items.length : 0,
      answer: '',
      replaying,
    } })
    const activeRequest = gateway.streamMessage(chatId, { content }, (event) => {
      if (isCurrent()) applyStreamEvent(event)
    }, {
      signal: activeController.signal,
      headers: { 'Idempotency-Key': requestId },
    })
      .then(async () => {
        if (!isCurrent()) return
        const loaded = await context.loadMessages(chatId, true)
        if (isCurrent()) {
          context.publish({
            ...context.getState(),
            sending: loaded ? { status: 'idle' } : { status: 'error', error: context.messageError(), attempt },
          })
        }
      })
      .catch((error: unknown) => {
        if (!isCurrent() || activeController.signal.aborted) return
        if (isUnauthorized(error)) {
          context.reset()
          context.session.expireSession()
          return
        }
        const failure = sendFailure(attempt, error)
        context.publish({ ...context.getState(), sending: failure })
        if (failure.operationStatus !== undefined) void context.loadMessages(chatId, true)
      })
      .finally(() => {
        if (request === activeRequest) {
          request = undefined
          controller = undefined
        }
      })
    request = activeRequest
    return activeRequest
  }

  function applyStreamEvent(event: ChatStreamEvent): void {
    const state = context.getState()
    const { sending } = state
    if (sending.status !== 'sending') return

    if (event.type === 'status') context.publish({ ...state, sending: { ...sending, label: event.label } })
    if (event.type === 'delta') context.publish({ ...state, sending: { ...sending, answer: sending.answer + event.text } })
    if (event.type === 'reset') context.publish({ ...state, sending: { ...sending, answer: '' } })
  }

  function checkMessageRequest(): Promise<void> {
    const failure = getSelectedSendFailure(context.getState())
    if (!failure || request) return Promise.resolve()
    if (statusRequest) return statusRequest

    const { chatId, requestId } = failure.attempt
    const operationRevision = context.revision()
    const activeController = new AbortController()
    statusController = activeController
    const isCurrent = () => context.current(operationRevision) && getSelectedSendFailure(context.getState()) === failure
    const activeRequest = gateway.getMessageRequestStatus(chatId, requestId, { signal: activeController.signal })
      .then(async (result) => {
        if (!isCurrent()) return
        if (result.status === 'completed') {
          const loaded = await context.loadMessages(chatId)
          if (loaded && isCurrent()) {
            context.publish({ ...context.getState(), sending: { status: 'idle' } })
          }
          return
        }

        const processing = result.status === 'processing'
        context.publish({
          ...context.getState(),
          sending: {
            ...failure,
            error: new Error(processing ? 'Запрос ещё выполняется.' : 'Результат запроса неизвестен.'),
            operationStatus: result.status,
            retry: !processing && failure.retry === 'restart' ? 'restart' : undefined,
          },
        })
      })
      .catch((error: unknown) => {
        if (activeController.signal.aborted || !isCurrent()) return
        if (isUnauthorized(error)) {
          context.reset()
          context.session.expireSession()
          return
        }
        if (error instanceof ApiError && error.status === 404 && failure.retry === 'replay') return
        context.publish({ ...context.getState(), sending: { ...failure, error: normalizeError(error) } })
      })
      .finally(() => {
        if (statusRequest === activeRequest) {
          statusRequest = undefined
          statusController = undefined
        }
      })
    statusRequest = activeRequest
    return activeRequest
  }

  function cancelStatusCheck(): void {
    statusController?.abort()
    statusController = undefined
    statusRequest = undefined
  }

  return {
    sendMessage,
    retryMessage,
    checkMessageRequest,
    reset: () => {
      controller?.abort()
      request = undefined
      controller = undefined
      cancelStatusCheck()
    },
  }
}

function createRequestId(): string {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
    const random = Math.random() * 16 | 0
    const value = character === 'x' ? random : random & 3 | 8
    return value.toString(16)
  })
}
