import { ApiError, describeError } from '../../../shared/api'
import type { ChatState } from '../application/chat-state'
import type { ChatMessage as DomainChatMessage } from '../domain/chat'

export type ChatMessageAuthor = 'assistant' | 'user'

export type ChatMessage = {
  readonly id: string
  readonly author: ChatMessageAuthor
  readonly text: string
  readonly widget?: DomainChatMessage['widget']
  readonly choices?: DomainChatMessage['choices']
}

export type ChatDraftDecision =
  | { kind: 'empty' }
  | { kind: 'ready'; text: string }

export function mapChatMessagesToView(messages: readonly DomainChatMessage[]): readonly ChatMessage[] {
  return messages.map((message) => ({
    id: String(message.id),
    author: message.role,
    text: message.content ?? '',
    ...(message.role === 'assistant' ? { widget: message.widget, ...(message.choices ? { choices: message.choices } : {}) } : {}),
  }))
}

export function mapChatStateToView(state: Pick<ChatState, 'messages' | 'sending'>): readonly ChatMessage[] {
  const loaded = state.messages.status === 'success' ? state.messages.items : []
  const view = mapChatMessagesToView(loaded)
  const { sending } = state

  if (sending.status !== 'sending' || state.messages.status !== 'success' || loaded.length !== sending.baseline) {
    return view
  }

  const pending: ChatMessage[] = sending.replaying
    ? []
    : [{ id: `pending-${sending.requestId}`, author: 'user', text: sending.content }]

  if (sending.answer !== '') {
    pending.push({ id: `streaming-${sending.requestId}`, author: 'assistant', text: sending.answer })
  }

  return [...view, ...pending]
}

export function prepareChatDraft(draft: string): ChatDraftDecision {
  const text = draft.trim()
  return text ? { kind: 'ready', text } : { kind: 'empty' }
}

export function isChatDraftEmpty(draft: string): boolean {
  return prepareChatDraft(draft).kind === 'empty'
}

export function getChatErrorMessage(error: unknown): string {
  if (!(error instanceof ApiError)) {
    return describeError(error)
  }

  switch (error.status) {
    case 401:
      return 'Сессия завершена. Войдите снова.'
    case 403:
      return 'У вас нет доступа к этому чату.'
    case 409:
      if (error.code === 'idempotency_key_conflict') return 'Этот запрос уже связан с другим вопросом.'
      if (error.code === 'message_request_processing') return 'Запрос ещё обрабатывается.'
      if (error.code === 'message_request_unknown') return 'Результат запроса неизвестен. Проверьте статус или обновите историю.'
      return 'Выбранная база 1С отключена. Выберите другую базу.'
    case 422:
      return 'Проверьте данные запроса.'
    case 429:
      return 'Слишком много запросов. Попробуйте позже.'
    case 502:
      return 'Не удалось получить ответ. Обновите историю позже.'
    default:
      return error.kind === 'network' ? 'Нет связи с сервером. Обновите историю позже.' : describeError(error)
  }
}
