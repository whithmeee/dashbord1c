export type Theme = 'light' | 'dark'

export function createThemeStore(initialTheme: Theme, apply: (theme: Theme) => void) {
  let theme = initialTheme
  const listeners = new Set<() => void>()

  return {
    getSnapshot: () => theme,
    subscribe(listener: () => void) {
      listeners.add(listener)
      return () => { listeners.delete(listener) }
    },
    toggle() {
      theme = theme === 'light' ? 'dark' : 'light'
      apply(theme)
      listeners.forEach((listener) => listener())
    },
  }
}
