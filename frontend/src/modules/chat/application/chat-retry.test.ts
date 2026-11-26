import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '../../../shared/api'
import type { ChatGateway } from '../adapters/http/http-chat-gateway'
import { mapChatStreamEvent } from '../domain/chat-stream'
import { mapChatStateToView } from '../model/chat-view-model'
import { createChatStore } from './chat-store'

const question = 'Покажи продажи за месяц'
const chat = { id: 1, title: 'Продажи', integrationId: 7, createdAt: '2026-11-06T10:00:00Z' }
const message = {
  id: 10,
  chatId: 1,
  integrationId: 7,
  role: 'user' as const,
  content: question,
  widget: null,
  createdAt: '2026-11-06T10:01:00Z',
}

async function startChat(streamMessage: ChatGateway['streamMessage']) {
  const gateway: ChatGateway = {
    listChats: vi.fn().mockResolvedValue([chat, { ...chat, id: 2, title: 'Закупки' }]),
    listMessages: vi.fn().mockResolvedValue([message]),
    createChat: vi.fn(),
    updateChat: vi.fn(),
    deleteChat: vi.fn(),
    streamMessage,
    getMessageRequestStatus: vi.fn().mockResolvedValue({ status: 'unknown', requestId: 'unused' }),
  }
  const store = createChatStore(gateway)
  await store.loadChats()
  await store.selectChat(1)
  await store.sendMessage({ content: question })

  return store
}

describe('retrying a chat message', () => {
  it('reuses the key after a connection failure and deduplicates repeat clicks', async () => {
    const stream = vi.fn<ChatGateway['streamMessage']>()
      .mockRejectedValueOnce(ApiError.network(new Error('Connection lost')))
      .mockResolvedValueOnce(undefined)
    const store = await startChat(stream)
    expect(stream).toHaveBeenCalledTimes(1)
    const headers = stream.mock.calls[0][3]?.headers

    const retry = store.retryMessage()
    void store.retryMessage()

    expect(mapChatStateToView(store.getSnapshot())).toEqual([{ id: '10', author: 'user', text: question }])
    await retry
    expect(stream).toHaveBeenCalledTimes(2)
    expect(stream).toHaveBeenLastCalledWith(1, { content: question }, expect.any(Function), expect.objectContaining({ headers }))
    expect(store.getSnapshot().sending).toEqual({ status: 'idle' })
  })

  it('starts a new attempt through an explicit retry after a terminal stream error', async () => {
    const stream = vi.fn<ChatGateway['streamMessage']>()
      .mockImplementationOnce(async () => {
        mapChatStreamEvent({ event: 'error', data: { code: 'message_request_unknown' } })
      })
      .mockResolvedValueOnce(undefined)
    const store = await startChat(stream)
    expect(stream).toHaveBeenCalledTimes(1)

    await store.retryMessage()

    expect(stream).toHaveBeenCalledTimes(2)
    expect(stream.mock.calls[1][0]).toBe(1)
    expect(stream.mock.calls[1][1]).toEqual({ content: question })
    expect(stream.mock.calls[1][3]?.headers?.['Idempotency-Key']).not.toBe(stream.mock.calls[0][3]?.headers?.['Idempotency-Key'])
  })

  it('keeps an operation reported as unknown by the server from starting a new attempt', async () => {
    const stream = vi.fn<ChatGateway['streamMessage']>()
      .mockRejectedValue(new ApiError('Unknown request', { kind: 'http', status: 409, code: 'message_request_unknown' }))
    const store = await startChat(stream)

    await store.retryMessage()

    expect(stream).toHaveBeenCalledTimes(1)
  })

  it('does not send the failed question to the newly selected chat', async () => {
    const stream = vi.fn<ChatGateway['streamMessage']>()
      .mockRejectedValue(new ApiError('Rate limited', { kind: 'http', status: 429 }))
    const store = await startChat(stream)
    await store.selectChat(2)

    await store.retryMessage()

    expect(stream).toHaveBeenCalledTimes(1)
  })
})
