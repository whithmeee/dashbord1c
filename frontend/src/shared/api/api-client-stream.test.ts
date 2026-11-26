import { describe, expect, it, vi } from 'vitest'
import { createApiClient } from './api-client'
import { ApiError } from './api-error'
import type { ServerEvent } from './server-events'

function eventStream(...chunks: string[]): Response {
  const encoder = new TextEncoder()
  const body = new ReadableStream<Uint8Array>({
    start(controller) {
      chunks.forEach((chunk) => controller.enqueue(encoder.encode(chunk)))
      controller.close()
    },
  })

  return new Response(body, { headers: { 'content-type': 'text/event-stream; charset=UTF-8' } })
}

function clientFor(...responses: Response[]) {
  const fetcher = vi.fn().mockResolvedValueOnce(new Response(null, { status: 204 }))
  responses.forEach((response) => fetcher.mockResolvedValueOnce(response))

  return { fetcher, client: createApiClient({ baseUrl: '', fetcher, readCookie: () => 'csrf-token' }) }
}

describe('API client event streams', () => {
  it('posts with the CSRF token, asks for an event stream and delivers events as they arrive', async () => {
    const { fetcher, client } = clientFor(eventStream('event: status\ndata: {"label":"Ищу"}\n\n', 'event: delta\ndata: {"text":"Привет"}\n\n'))
    const events: ServerEvent[] = []

    await client.postStream('/api/chats/4/messages/stream', { content: 'Вопрос' }, (event) => events.push(event), { headers: { 'Idempotency-Key': 'key-1' } })

    expect(events).toEqual([
      { event: 'status', data: { label: 'Ищу' } },
      { event: 'delta', data: { text: 'Привет' } },
    ])
    expect(fetcher).toHaveBeenLastCalledWith('/api/chats/4/messages/stream', {
      body: JSON.stringify({ content: 'Вопрос' }),
      credentials: 'include',
      headers: {
        Accept: 'application/json, text/event-stream',
        'Content-Type': 'application/json',
        'Idempotency-Key': 'key-1',
        'X-XSRF-TOKEN': 'csrf-token',
      },
      method: 'POST',
      signal: undefined,
    })
  })

  it('hands a plain JSON answer, such as the replay of a finished request, to the listener as a message', async () => {
    const { client } = clientFor(Response.json({ id: 9, content: 'Готово' }))
    const events: ServerEvent[] = []

    await client.postStream('/api/chats/4/messages/stream', {}, (event) => events.push(event))

    expect(events).toEqual([{ event: 'message', data: { id: 9, content: 'Готово' } }])
  })

  it('raises HTTP errors before any event', async () => {
    const { client } = clientFor(Response.json({ message: 'Запрос ещё выполняется.', code: 'message_request_processing' }, { status: 409 }))
    const listener = vi.fn()

    await expect(client.postStream('/api/chats/4/messages/stream', {}, listener)).rejects.toMatchObject({
      status: 409,
      code: 'message_request_processing',
    })
    expect(listener).not.toHaveBeenCalled()
  })

  it('refreshes the CSRF token once when the session token has expired', async () => {
    const { fetcher, client } = clientFor(Response.json({ message: 'CSRF token mismatch.' }, { status: 419 }), new Response(null, { status: 204 }), eventStream('event: reset\ndata: {}\n\n'))
    const events: ServerEvent[] = []

    await client.postStream('/api/chats/4/messages/stream', {}, (event) => events.push(event))

    expect(events).toEqual([{ event: 'reset', data: {} }])
    expect(fetcher).toHaveBeenCalledTimes(4)
  })

  it('reports a connection that breaks in the middle of the answer as a network error', async () => {
    const body = new ReadableStream<Uint8Array>({
      start(controller) {
        controller.enqueue(new TextEncoder().encode('event: delta\ndata: {"text":"Часть"}\n\n'))
        controller.error(new TypeError('network error'))
      },
    })
    const { client } = clientFor(new Response(body, { headers: { 'content-type': 'text/event-stream' } }))
    const events: ServerEvent[] = []

    await expect(client.postStream('/api/chats/4/messages/stream', {}, (event) => events.push(event))).rejects.toMatchObject({ kind: 'network' })
    expect(events.length).toBeLessThanOrEqual(1)
  })

  it('lets errors raised by the listener through untouched', async () => {
    const { client } = clientFor(eventStream('event: error\ndata: {"code":"x"}\n\n'))
    const failure = new ApiError('Не удалось получить ответ.', { kind: 'http', status: 502, code: 'message_request_unknown' })

    await expect(client.postStream('/api/chats/4/messages/stream', {}, () => {
      throw failure
    })).rejects.toBe(failure)
  })
})
