import { ApiError, type ServerEvent } from '../../../shared/api'
import type { ChatMessage } from './chat'
import { mapMessage } from './chat-mapper'

export type ChatStreamEvent =
  | { readonly type: 'status'; readonly label: string }
  | { readonly type: 'delta'; readonly text: string }
  | { readonly type: 'reset' }
  | { readonly type: 'message'; readonly message: ChatMessage }

export class ChatStreamFailure extends ApiError {
  constructor(message: string) {
    super(message, { kind: 'http', status: 502, code: 'message_request_unknown' })
  }
}

export function mapChatStreamEvent(event: ServerEvent): ChatStreamEvent | undefined {
  const data = isRecord(event.data) ? event.data : {}

  switch (event.event) {
    case 'status':
      return typeof data.label === 'string' ? { type: 'status', label: data.label } : undefined
    case 'delta':
      return typeof data.text === 'string' ? { type: 'delta', text: data.text } : undefined
    case 'reset':
      return { type: 'reset' }
    case 'message':
      return { type: 'message', message: mapMessage(event.data) }
    case 'error':
      throw streamError(data)
    default:
      return undefined
  }
}

function streamError(data: Record<string, unknown>): ApiError {
  const message = typeof data.message === 'string' ? data.message : 'Не удалось получить ответ.'
  if (data.code === 'message_request_unknown') {
    return new ChatStreamFailure(message)
  }

  return new ApiError(message, {
    kind: 'http',
    status: 502,
    code: typeof data.code === 'string' ? data.code : 'message_request_unknown',
  })
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}
