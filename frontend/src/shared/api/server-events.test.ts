import { describe, expect, it } from 'vitest'
import { readServerEvents, type ServerEvent } from './server-events'

function streamOf(...chunks: string[]): ReadableStream<Uint8Array> {
  const encoder = new TextEncoder()

  return new ReadableStream({
    start(controller) {
      chunks.forEach((chunk) => controller.enqueue(encoder.encode(chunk)))
      controller.close()
    },
  })
}

async function read(...chunks: string[]): Promise<ServerEvent[]> {
  const events: ServerEvent[] = []
  await readServerEvents(streamOf(...chunks), (event) => events.push(event))

  return events
}

describe('server event reader', () => {
  it('reads named events with JSON data', async () => {
    expect(await read('event: status\ndata: {"label":"Ищу"}\n\nevent: delta\ndata: {"text":"Привет"}\n\n')).toEqual([
      { event: 'status', data: { label: 'Ищу' } },
      { event: 'delta', data: { text: 'Привет' } },
    ])
  })

  it('assembles an event that arrives in several chunks, even inside a multi-byte letter', async () => {
    const encoder = new TextEncoder()
    const bytes = encoder.encode('event: delta\ndata: {"text":"Ответ"}\n\n')
    const cut = bytes.indexOf(0xd0) + 1
    const stream = new ReadableStream<Uint8Array>({
      start(controller) {
        controller.enqueue(bytes.slice(0, cut))
        controller.enqueue(bytes.slice(cut, cut + 7))
        controller.enqueue(bytes.slice(cut + 7))
        controller.close()
      },
    })
    const events: ServerEvent[] = []

    await readServerEvents(stream, (event) => events.push(event))

    expect(events).toEqual([{ event: 'delta', data: { text: 'Ответ' } }])
  })

  it('accepts Windows line endings and an event without a name', async () => {
    expect(await read('data: {"a":1}\r\n\r\nevent: reset\r\ndata: {}\r\n\r\n')).toEqual([
      { event: 'message', data: { a: 1 } },
      { event: 'reset', data: {} },
    ])
  })

  it('delivers a last event the server did not terminate and skips what is not JSON or has no data', async () => {
    expect(await read(': keep-alive\n\nevent: broken\ndata: {oops\n\nevent: message\ndata: {"id":7}')).toEqual([
      { event: 'message', data: { id: 7 } },
    ])
  })
})
