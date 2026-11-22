import { useEffect, useState } from 'react'
import { THINKING_MESSAGES, THINKING_STEP_MS } from '../model/chat-thinking'

export function ChatThinkingIndicator() {
  const [messageIndex, setMessageIndex] = useState(0)

  useEffect(() => {
    const interval = setInterval(() => {
      setMessageIndex((index) => (index + 1) % THINKING_MESSAGES.length)
    }, THINKING_STEP_MS)
    return () => clearInterval(interval)
  }, [])

  return (
    <div className="chat-thinking" role="status" aria-live="polite">
      <span className="chat-thinking-loader" data-testid="chat-thinking-loader" aria-hidden="true" />
      <span key={messageIndex} className="chat-thinking-text">
        {THINKING_MESSAGES[messageIndex]}
      </span>
    </div>
  )
}
