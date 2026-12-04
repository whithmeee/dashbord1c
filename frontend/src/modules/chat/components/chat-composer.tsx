import { useRef, type FormEvent, type KeyboardEvent } from 'react'
import { ArrowUp, Paperclip } from 'lucide-react'
import { getChatErrorMessage } from '../model/chat-view-model'

const starterPrompts = [
  ['Кто нам должен', 'Покажи дебиторку на сегодня'],
  ['Кому мы должны', 'Кому и сколько мы должны на сегодня?'],
  ['Сравнить продажи', 'Сравни продажи за прошлый месяц'],
  ['Сколько нам оплатили', 'Сколько денег нам оплатили за прошлый месяц?'],
  ['Сколько мы оплатили', 'Сколько мы оплатили за прошлый месяц?'],
  ['Проверить закрытие месяца', 'Проверь прошлый месяц перед закрытием'],
] as const

type ChatComposerProps = {
  draft: string
  isSendDisabled: boolean
  isSending: boolean
  sendError?: Error
  operationStatus?: 'processing' | 'unknown'
  onRefresh: () => void
  onCheckStatus: () => void
  onRetry?: () => void
  onDraftChange: (draft: string) => void
  onKeyDown: (event: KeyboardEvent<HTMLTextAreaElement>) => void
  onSubmit: (event: FormEvent<HTMLFormElement>) => void
  onOpenDocuments?: () => void
  showPrompts?: boolean
}

export function ChatComposer({
  draft,
  isSendDisabled,
  isSending,
  sendError,
  operationStatus,
  onRefresh,
  onCheckStatus,
  onRetry,
  onDraftChange,
  onKeyDown,
  onSubmit,
  onOpenDocuments,
  showPrompts,
}: ChatComposerProps) {
  const inputRef = useRef<HTMLTextAreaElement>(null)

  return (
    <footer className="chat-composer-area">
      {sendError && <div className="chat-send-error" role="alert">
        <span>{getChatErrorMessage(sendError)}</span>
        {onRetry && <button className="chat-retry-button" type="button" onClick={onRetry}>Повторить</button>}
        {operationStatus && <button type="button" onClick={onCheckStatus}>Проверить статус</button>}
        <button type="button" onClick={onRefresh}>Обновить историю</button>
      </div>}
      {showPrompts && !isSending && !draft && (
        <div className="chat-starter-prompts" role="group" aria-label="Готовые запросы">
          {starterPrompts.map(([label, prompt]) => (
            <button key={label} type="button" className="cabinet-button" onClick={() => {
              onDraftChange(prompt)
              inputRef.current?.focus()
            }}>{label}</button>
          ))}
        </div>
      )}
      <form className="chat-composer" onSubmit={onSubmit}>
        <textarea
          ref={inputRef}
          aria-label="Сообщение"
          data-testid="chat-input"
          enterKeyHint="send"
          placeholder="Напишите сообщение..."
          rows={2}
          value={draft}
          onChange={(event) => onDraftChange(event.target.value)}
          onKeyDown={onKeyDown}
        />
        <div className="chat-composer-actions">
          {onOpenDocuments && (
            <button className="chat-attachment-button" type="button" onClick={onOpenDocuments}>
              <Paperclip size={18} />
              <span>Загрузить документ</span>
            </button>
          )}
          <button
            className="chat-send-button"
            type="submit"
            aria-label="Отправить сообщение"
            disabled={isSendDisabled}
            aria-busy={isSending}
          >
            <ArrowUp size={19} />
          </button>
        </div>
      </form>
      <p className="chat-disclaimer">
        ИИ может допускать ошибки. Проверяйте важную информацию.
      </p>
    </footer>
  )
}
