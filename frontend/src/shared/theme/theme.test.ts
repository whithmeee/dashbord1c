import { afterEach, describe, expect, it, vi } from 'vitest'
import { applyTheme, readTheme, themeStorageKey } from './theme-browser'
import { createThemeStore } from './theme-store'
import { revealTheme } from './theme-reveal'

afterEach(() => vi.unstubAllGlobals())

describe('theme preference', () => {
  it('restores only valid selections and tolerates blocked storage', () => {
    const getItem = vi.fn().mockReturnValueOnce('dark').mockReturnValueOnce('auto')
    const browser = { localStorage: { getItem } } as unknown as Window
    expect(readTheme(browser)).toBe('dark')
    expect(readTheme(browser)).toBe('light')
    expect(getItem).toHaveBeenCalledWith(themeStorageKey)
    expect(readTheme({ get localStorage(): Storage { throw new Error('blocked') } } as Window)).toBe('light')
  })

  it('updates the root even when writing the preference fails', () => {
    const root = { classList: { toggle: vi.fn() }, style: { colorScheme: 'light' } } as unknown as HTMLElement
    const setItem = vi.fn(() => { throw new Error('blocked') })
    applyTheme('dark', root, { localStorage: { setItem } } as unknown as Window)
    expect(root.classList.toggle).toHaveBeenCalledWith('dark', true)
    expect(root.style.colorScheme).toBe('dark')
    expect(setItem).toHaveBeenCalledWith(themeStorageKey, 'dark')
  })

  it('publishes the same snapshot to every subscriber', () => {
    const apply = vi.fn()
    const store = createThemeStore('light', apply)
    const snapshots: string[] = []
    const unsubscribe = store.subscribe(() => snapshots.push(store.getSnapshot()))
    store.subscribe(() => snapshots.push(store.getSnapshot()))
    store.toggle()
    unsubscribe()
    store.toggle()
    expect(snapshots).toEqual(['dark', 'dark', 'light'])
    expect(apply.mock.calls).toEqual([['dark'], ['light']])
  })
})

describe('theme reveal', () => {
  const button = {
    getBoundingClientRect: () => ({ left: 20, top: 30, width: 40, height: 40 }),
  } as HTMLElement

  it('reveals the new root snapshot from the control and reaches the farthest corner', async () => {
    const animate = vi.fn<(frames: { clipPath: string[] }, options: KeyframeAnimationOptions) => { cancel(): void }>(() => ({ cancel: vi.fn() }))
    const apply = vi.fn()
    const classList = { add: vi.fn(), remove: vi.fn() }
    vi.stubGlobal('window', { innerWidth: 200, innerHeight: 100, matchMedia: () => ({ matches: false }) })
    vi.stubGlobal('document', {
      documentElement: { animate, classList, style: { setProperty: vi.fn(), removeProperty: vi.fn() } },
      startViewTransition: (update: () => void) => {
        update()
        return { ready: Promise.resolve(), finished: Promise.resolve() }
      },
    })
    await revealTheme(button, apply)
    const [frames, options] = animate.mock.calls[0]
    expect(frames.clipPath[0]).toBe('circle(0% at 20% 50%)')
    const endRadius = Number(frames.clipPath[1].match(/^circle\((.+?)%/)?.[1])
    expect(endRadius * Math.hypot(200, 100) / Math.SQRT2 / 100).toBeCloseTo(Math.hypot(160, 50))
    expect(options).toMatchObject({ duration: 400, pseudoElement: '::view-transition-new(root)' })
    expect(apply).toHaveBeenCalledOnce()
    expect(classList.remove).toHaveBeenCalledWith('theme-reveal')
  })

  it('changes theme immediately when the browser has no view transitions', async () => {
    vi.stubGlobal('window', { matchMedia: () => ({ matches: false }) })
    vi.stubGlobal('document', { documentElement: {} })
    const apply = vi.fn()
    const pending = revealTheme(button, apply)
    expect(apply).toHaveBeenCalledOnce()
    await pending
  })

  it('skips the supported animation when reduced motion is requested', async () => {
    const startViewTransition = vi.fn()
    vi.stubGlobal('window', { matchMedia: () => ({ matches: true }) })
    vi.stubGlobal('document', { documentElement: { animate: vi.fn() }, startViewTransition })
    const apply = vi.fn()
    await revealTheme(button, apply)
    expect(apply).toHaveBeenCalledOnce()
    expect(startViewTransition).not.toHaveBeenCalled()
  })
})
