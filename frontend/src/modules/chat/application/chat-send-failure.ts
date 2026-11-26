import { ApiError } from '../../../shared/api'
import { ChatStreamFailure } from '../domain/chat-stream'
import type { ChatSendAttempt, ChatSendFailure, ChatState } from './chat-state'

export function getChatIntegrationId(state: ChatState, chatId: number): number | undefined {
  return state.chats.status === 'success'
    ? state.chats.items.find((chat) => chat.id === chatId)?.integrationId
    : undefined
}

export function getSelectedSendFailure(state: ChatState): ChatSendFailure | undefined {
  const { sending, selectedChatId } = state
  if (sending.status !== 'error' || sending.attempt.chatId !== selectedChatId) return undefined

  return getChatIntegrationId(state, selectedChatId) === sending.attempt.integrationId ? sending : undefined
}

export function sendFailure(attempt: ChatSendAttempt, error: unknown): ChatSendFailure {
  const failure: ChatSendFailure = { status: 'error', attempt, error: normalizeError(error) }
  if (error instanceof ChatStreamFailure) {
    return { ...failure, operationStatus: 'unknown', retry: 'restart' }
  }
  if (!(error instanceof ApiError)) return failure

  switch (error.code) {
    case 'message_request_processing':
      return { ...failure, operationStatus: 'processing' }
    case 'message_request_unknown':
      return { ...failure, operationStatus: 'unknown' }
  }

  if (error.kind === 'network' || (error.status !== undefined && error.status >= 500)) {
    return { ...failure, operationStatus: 'unknown', retry: 'replay' }
  }
  if (error.kind === 'csrf' || error.status === 429) {
    return { ...failure, retry: 'replay' }
  }

  return failure
}

export function normalizeError(error: unknown): Error {
  return error instanceof Error ? error : new Error('Chat request failed')
}

export function isUnauthorized(error: unknown): boolean {
  return error instanceof ApiError && error.status === 401
}
