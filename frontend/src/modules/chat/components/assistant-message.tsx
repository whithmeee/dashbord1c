import { Download, Sparkles } from 'lucide-react'
import type { ChatMessage } from '../model/chat-message'
import { ChatMarkdown } from './chat-markdown'
import { buildApiUrl, resolveApiBaseUrl } from '../../../shared/api/api-config'
import { isVisibleWidgetColumn } from './chat-widget-format'
import { ChatWidgetTable } from './chat-widget-table'

type AssistantMessageProps = {
  message: ChatMessage
  chatId?: number
  onChoose?: (choice: string) => void
}

export function AssistantMessage({ message, chatId, onChoose }: AssistantMessageProps) {
  return (
    <article className="chat-message chat-message-assistant">
      <span className="chat-assistant-avatar">
        <Sparkles size={17} />
      </span>
      <div className="chat-message-content">
        <strong>Ассистент</strong>
        {message.text && <ChatMarkdown text={message.text} />}
        {message.widget && <ChatWidgetTable widget={message.widget} />}
        {chatId !== undefined && /^\d+$/.test(message.id) && message.widget?.columns.some(({ key }) => isVisibleWidgetColumn(key)) && (
          <a className="cabinet-button chat-export" href={buildApiUrl(resolveApiBaseUrl(import.meta.env.VITE_API_BASE_URL), `/api/chats/${chatId}/messages/${message.id}/export`)} download>
            <Download size={16} aria-hidden="true" /> Скачать Excel
          </a>
        )}
        {onChoose && message.choices && message.choices.length > 0 && (
          <div className="chat-message-choices" role="group" aria-label="Варианты ответа">
            {message.choices.map((choice) => (
              <button className="cabinet-button" type="button" key={choice} onClick={() => onChoose(choice)}>{choice}</button>
            ))}
          </div>
        )}
      </div>
    </article>
  )
}
