import { describe, expect, it, vi } from 'vitest'
import type { ApiClient } from '../../../../shared/api'
import { ApiError } from '../../../../shared/api'
import { createHttpChatGateway } from './http-chat-gateway'

const chatResponse = {
  id: 4,
  integration_id: 9,
  integration: null,
  title: 'Продажи',
  created_at: '2026-11-05T12:00:00Z',
}

const messageResponse = {
  id: 10,
  chat_id: 4,
  integration_id: 9,
  role: 'assistant',
  content: 'Готово',
  widget: null,
  created_at: '2026-11-05T12:02:00Z',
}

describe('createHttpChatGateway', () => {
  it('uses chat and message endpoints with AbortSignal', async () => {
    const get = vi.fn()
      .mockResolvedValueOnce([chatResponse])
      .mockResolvedValueOnce([messageResponse])
    const gateway = createHttpChatGateway({ get } as unknown as ApiClient)
    const signal = new AbortController().signal

    await expect(gateway.listChats({ signal })).resolves.toHaveLength(1)
    await expect(gateway.listMessages(4, { signal })).resolves.toHaveLength(1)
    expect(get).toHaveBeenNthCalledWith(1, '/api/chats', { signal })
    expect(get).toHaveBeenNthCalledWith(2, '/api/chats/4/messages', { signal })
  })

  it('maps create, update and delete operations', async () => {
    const post = vi.fn().mockResolvedValueOnce(chatResponse)
    const patch = vi.fn().mockResolvedValue(chatResponse)
    const deleteRequest = vi.fn().mockResolvedValue(undefined)
    const gateway = createHttpChatGateway({ post, patch, delete: deleteRequest } as unknown as ApiClient)

    await gateway.createChat({ integrationId: 9, title: 'Продажи' })
    await gateway.updateChat(4, { integrationId: 9 })
    await gateway.deleteChat(4)

    expect(post).toHaveBeenCalledWith('/api/chats', { integration_id: 9, title: 'Продажи' }, {})
    expect(patch).toHaveBeenCalledWith('/api/chats/4', { integration_id: 9 }, {})
    expect(deleteRequest).toHaveBeenCalledWith('/api/chats/4', {})
  })

  it('streams the answer with an idempotency key and maps every event', async () => {
    const postStream = vi.fn().mockImplementation(async (_path, _body, onEvent) => {
      onEvent({ event: 'status', data: { stage: 'reading', label: 'Читаю данные из 1С…' } })
      onEvent({ event: 'delta', data: { text: 'Выручка ' } })
      onEvent({ event: 'reset', data: {} })
      onEvent({ event: 'message', data: messageResponse })
      onEvent({ event: 'unknown', data: {} })
    })
    const gateway = createHttpChatGateway({ postStream } as unknown as ApiClient)
    const headers = { 'Idempotency-Key': '11111111-1111-4111-8111-111111111111' }
    const events: unknown[] = []

    await gateway.streamMessage(4, { content: 'Покажи продажи' }, (event) => events.push(event), { headers })

    expect(postStream).toHaveBeenCalledWith('/api/chats/4/messages/stream', { content: 'Покажи продажи' }, expect.any(Function), { headers })
    expect(events).toEqual([
      { type: 'status', label: 'Читаю данные из 1С…' },
      { type: 'delta', text: 'Выручка ' },
      { type: 'reset' },
      expect.objectContaining({ type: 'message', message: expect.objectContaining({ id: 10, content: 'Готово' }) }),
    ])
  })

  it('turns an error event of the stream into an unknown request error', async () => {
    const postStream = vi.fn().mockImplementation(async (_path, _body, onEvent) => {
      onEvent({ event: 'error', data: { message: 'Не удалось получить ответ.', code: 'message_request_unknown' } })
    })
    const gateway = createHttpChatGateway({ postStream } as unknown as ApiClient)

    await expect(gateway.streamMessage(4, { content: 'Повтори' }, () => undefined)).rejects.toMatchObject({
      status: 502,
      code: 'message_request_unknown',
      message: 'Не удалось получить ответ.',
    })
  })

  it('treats a stream that ends before the final message as an interrupted send', async () => {
    const postStream = vi.fn().mockImplementation(async (_path, _body, onEvent) => {
      onEvent({ event: 'delta', data: { text: 'Выручка ' } })
    })
    const gateway = createHttpChatGateway({ postStream } as unknown as ApiClient)

    await expect(gateway.streamMessage(4, { content: 'Покажи продажи' }, () => undefined))
      .rejects.toMatchObject({ kind: 'network' })
    expect(postStream).toHaveBeenCalledTimes(1)
  })

  it('reads message request status', async () => {
    const id = '11111111-1111-4111-8111-111111111111'
    const get = vi.fn().mockResolvedValue({ request_id: id, status: 'processing' })
    const gateway = createHttpChatGateway({ get } as unknown as ApiClient)

    await expect(gateway.getMessageRequestStatus(4, id)).resolves.toEqual({ requestId: id, status: 'processing' })

    expect(get).toHaveBeenCalledWith(`/api/chats/4/message-requests/${id}`, {})
  })

  it.each([401, 403, 409, 422, 429, 502])('passes HTTP %s of a stream through without retrying', async (status) => {
    const error = new ApiError('Request failed', { kind: 'http', status })
    const postStream = vi.fn().mockRejectedValue(error)
    const gateway = createHttpChatGateway({ postStream } as unknown as ApiClient)

    await expect(gateway.streamMessage(4, { content: 'Повтори' }, () => undefined)).rejects.toBe(error)
    expect(postStream).toHaveBeenCalledTimes(1)
  })
})
