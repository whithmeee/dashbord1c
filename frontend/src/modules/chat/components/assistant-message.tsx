import { Sparkles } from 'lucide-react'
import type { ChatMessage } from '../model/chat-message'
import { ChatMarkdown } from './chat-markdown'
import { ChatWidgetTable } from './chat-widget-table'

type AssistantMessageProps = {
  message: ChatMessage
  onChoose?: (choice: string) => void
}

export function AssistantMessage({ message, onChoose }: AssistantMessageProps) {
  return (
    <article className="chat-message chat-message-assistant">
      <span className="chat-assistant-avatar">
        <Sparkles size={17} />
      </span>
      <div className="chat-message-content">
        <strong>Ассистент</strong>
        {message.text && <ChatMarkdown text={message.text} />}
        {message.widget && <ChatWidgetTable widget={message.widget} />}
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
