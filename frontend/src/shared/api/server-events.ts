export type ServerEvent = {
  readonly event: string
  readonly data: unknown
}

export async function readServerEvents(
  body: ReadableStream<Uint8Array>,
  onEvent: (event: ServerEvent) => void,
): Promise<void> {
  const reader = body.getReader()
  const decoder = new TextDecoder()
  let buffer = ''

  for (;;) {
    const { done, value } = await reader.read()

    if (done) {
      break
    }

    buffer = dispatch(buffer + decoder.decode(value, { stream: true }), onEvent)
  }

  dispatch(`${buffer}${decoder.decode()}\n\n`, onEvent)
}

function dispatch(buffer: string, onEvent: (event: ServerEvent) => void): string {
  const blocks = buffer.replace(/\r\n/g, '\n').split('\n\n')
  const rest = blocks.pop() ?? ''

  for (const block of blocks) {
    const event = parseBlock(block)

    if (event) {
      onEvent(event)
    }
  }

  return rest
}

function parseBlock(block: string): ServerEvent | undefined {
  let event = 'message'
  const data: string[] = []

  for (const line of block.split('\n')) {
    if (line.startsWith('event:')) {
      event = line.slice('event:'.length).trim()
    } else if (line.startsWith('data:')) {
      data.push(line.slice('data:'.length).trim())
    }
  }

  if (data.length === 0) {
    return undefined
  }

  try {
    return { event, data: JSON.parse(data.join('\n')) }
  } catch {
    return undefined
  }
}
