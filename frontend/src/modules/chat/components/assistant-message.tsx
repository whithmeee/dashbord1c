import { Sparkles } from 'lucide-react'
import Markdown from 'react-markdown'
import type { ChatMessage } from '../model/chat-message'
import { ChatWidgetTable } from './chat-widget-table'

type AssistantMessageProps = {
  message: ChatMessage
}

export function AssistantMessage({ message }: AssistantMessageProps) {
  return (
    <article className="chat-message chat-message-assistant">
      <span className="chat-assistant-avatar">
        <Sparkles size={17} />
      </span>
      <div className="chat-message-content">
        <strong>Ассистент</strong>
        {message.text && (
          <div className="chat-markdown">
            <Markdown skipHtml disallowedElements={['img']}>
              {message.text}
            </Markdown>
          </div>
        )}
        {message.widget && <ChatWidgetTable widget={message.widget} />}
      </div>
    </article>
  )
}
