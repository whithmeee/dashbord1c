import { describe, expect, it } from 'vitest'
import { ApiError } from '../../../shared/api'
import type { ChatMessage } from '../domain/chat'
import { getChatErrorMessage, mapChatMessagesToView, mapChatStateToView } from './chat-view-model'

const message: ChatMessage = {
  id: 4,
  chatId: 2,
  integrationId: 7,
  role: 'assistant',
  content: 'Готово',
  widget: {
    title: 'Продажи',
    columns: [{ key: 'amount', label: 'Сумма', type: 'money' }],
    rows: [{ amount: 100 }],
    totals: { amount: 100 },
  },
  createdAt: '2026-11-06T10:00:00Z',
}

describe('chat view model', () => {
  it('maps backend messages without losing widget data', () => {
    expect(mapChatMessagesToView([message])).toEqual([{
      id: '4',
      author: 'assistant',
      text: 'Готово',
      widget: message.widget,
    }])
  })

  it('maps an empty history to an empty view', () => {
    expect(mapChatMessagesToView([])).toEqual([])
  })

  it.each([
    [401, 'Сессия завершена. Войдите снова.'],
    [403, 'У вас нет доступа к этому чату.'],
    [409, 'Выбранная база 1С отключена. Выберите другую базу.'],
    [422, 'Проверьте данные запроса.'],
    [429, 'Слишком много запросов. Попробуйте позже.'],
    [502, 'Не удалось получить ответ. Обновите историю позже.'],
  ])('maps HTTP %s to a safe message', (status, expected) => {
    expect(getChatErrorMessage(new ApiError('technical', { kind: 'http', status }))).toBe(expected)
  })
})

describe('chat state view with a pending question', () => {
  const sent = { ...message, id: 3, role: 'user' as const, content: 'Раньше', widget: null }
  const sending = { status: 'sending' as const, requestId: 'req-1', content: 'График доходов за 2026 год', baseline: 1, answer: '' }

  it('shows the question as a user message right after sending', () => {
    const view = mapChatStateToView({ messages: { status: 'success', chatId: 2, items: [sent] }, sending })

    expect(view.map((item) => [item.author, item.text])).toEqual([['user', 'Раньше'], ['user', 'График доходов за 2026 год']])
  })

  it('does not duplicate the question once the history contains it', () => {
    const view = mapChatStateToView({ messages: { status: 'success', chatId: 2, items: [sent, { ...sent, id: 4, content: 'График доходов за 2026 год' }, message] }, sending })

    expect(view.map((item) => item.text)).toEqual(['Раньше', 'График доходов за 2026 год', 'Готово'])
  })

  it('shows only the history when nothing is being sent', () => {
    expect(mapChatStateToView({ messages: { status: 'success', chatId: 2, items: [sent] }, sending: { status: 'idle' } })).toHaveLength(1)
  })
})

describe('chat state view with a streamed answer', () => {
  const sent = { ...message, id: 3, role: 'user' as const, content: 'Раньше', widget: null }
  const streaming = { status: 'sending' as const, requestId: 'req-2', content: 'Выручка за год', baseline: 1, answer: 'Выручка за 2026 ' }

  it('shows the text written so far as an assistant message after the question', () => {
    const view = mapChatStateToView({ messages: { status: 'success', chatId: 2, items: [sent] }, sending: streaming })

    expect(view.map((item) => [item.author, item.text])).toEqual([
      ['user', 'Раньше'],
      ['user', 'Выручка за год'],
      ['assistant', 'Выручка за 2026 '],
    ])
    expect(view[2].widget).toBeUndefined()
  })

  it('shows no assistant message before the first words of the answer', () => {
    const view = mapChatStateToView({ messages: { status: 'success', chatId: 2, items: [sent] }, sending: { ...streaming, answer: '' } })

    expect(view.map((item) => item.author)).toEqual(['user', 'user'])
  })

  it('replaces the streamed text with the saved answer once the history holds it', () => {
    const saved = { ...message, id: 5, content: 'Выручка за 2026 год: 1 000.' }
    const view = mapChatStateToView({
      messages: { status: 'success', chatId: 2, items: [sent, { ...sent, id: 4, content: 'Выручка за год' }, saved] },
      sending: streaming,
    })

    expect(view.map((item) => item.text)).toEqual(['Раньше', 'Выручка за год', 'Выручка за 2026 год: 1 000.'])
  })
})
