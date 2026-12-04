import type { RefObject } from 'react'
import type { ChatMessage } from '../model/chat-message'
import { getChatErrorMessage } from '../model/chat-view-model'
import { AssistantMessage } from './assistant-message'
import { ChatThinkingIndicator } from './chat-thinking-indicator'
import { UserMessage } from './user-message'

type ChatMessageListProps = {
  chatId?: number
  conversationEndRef: RefObject<HTMLDivElement>
  messages: readonly ChatMessage[]
  status: 'idle' | 'loading' | 'success' | 'error'
  error?: Error
  isSending: boolean
  thinkingLabel?: string
  onRefresh: () => void
  onChoose?: (choice: string) => void
}

export function ChatMessageList({
  chatId,
  conversationEndRef,
  messages,
  status,
  error,
  isSending,
  thinkingLabel,
  onRefresh,
  onChoose,
}: ChatMessageListProps) {
  return (
    <div className="chat-conversation" aria-live="polite">
      <div className="chat-messages">
        <div className="chat-day-label">Сегодня</div>
        {status === 'loading' && <p className="chat-state-message">Загружаем историю…</p>}
        {status === 'idle' && <p className="chat-state-message">Выберите диалог, чтобы открыть историю.</p>}
        {status === 'error' && (
          <div className="chat-state-message">
            <p>{getChatErrorMessage(error)}</p>
            <button type="button" className="chat-refresh-button" onClick={onRefresh}>Обновить историю</button>
          </div>
        )}
        {status === 'success' && messages.length === 0 && <p className="chat-state-message">В этом диалоге пока нет сообщений.</p>}
        {status === 'success' && messages.map((message, index) =>
          message.author === 'assistant' ? (
            <AssistantMessage message={message} chatId={chatId} key={message.id} onChoose={index === messages.length - 1 ? onChoose : undefined} />
          ) : (
            <UserMessage message={message} key={message.id} />
          ),
        )}
        {isSending && <ChatThinkingIndicator label={thinkingLabel} />}
        <div ref={conversationEndRef} />
      </div>
    </div>
  )
}
