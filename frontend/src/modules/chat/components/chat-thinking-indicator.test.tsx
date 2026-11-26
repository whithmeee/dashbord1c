import { act, create } from 'react-test-renderer'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { THINKING_MESSAGES, THINKING_STEP_MS } from '../model/chat-thinking'
import { ChatThinkingIndicator } from './chat-thinking-indicator'

describe('ChatThinkingIndicator', () => {
  afterEach(() => vi.useRealTimers())

  it('shows a compact loader and rotates progress messages while sending', () => {
    vi.useFakeTimers()
    let renderer!: ReturnType<typeof create>
    act(() => {
      renderer = create(<ChatThinkingIndicator />)
    })

    expect(renderer.root.findByProps({ role: 'status' })).toBeTruthy()
    expect(renderer.root.findByProps({ 'data-testid': 'chat-thinking-loader' })).toBeTruthy()
    expect(renderer.toJSON()).toMatchObject({ children: expect.arrayContaining([expect.objectContaining({ children: [THINKING_MESSAGES[0]] })]) })

    act(() => {
      vi.advanceTimersByTime(THINKING_STEP_MS)
    })

    expect(renderer.toJSON()).toMatchObject({ children: expect.arrayContaining([expect.objectContaining({ children: [THINKING_MESSAGES[1]] })]) })
    act(() => renderer.unmount())
  })
})

describe('ChatThinkingIndicator with a status from the server', () => {
  it('shows the real stage instead of rotating generic messages', () => {
    vi.useFakeTimers()
    let renderer!: ReturnType<typeof create>
    act(() => {
      renderer = create(<ChatThinkingIndicator label="Читаю данные из 1С…" />)
    })

    act(() => {
      vi.advanceTimersByTime(THINKING_STEP_MS * 2)
    })

    expect(renderer.toJSON()).toMatchObject({ children: expect.arrayContaining([expect.objectContaining({ children: ['Читаю данные из 1С…'] })]) })
    act(() => renderer.unmount())
    vi.useRealTimers()
  })
})
