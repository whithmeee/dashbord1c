import { useSyncExternalStore } from 'react'
import { applyTheme, readTheme } from './theme-browser'
import { createThemeStore } from './theme-store'

const initialTheme = typeof window === 'undefined' ? 'light' : readTheme(window)
const themeStore = createThemeStore(initialTheme, (theme) => {
  applyTheme(theme, document.documentElement, window)
})

export const toggleTheme = themeStore.toggle

export function useTheme() {
  return useSyncExternalStore(themeStore.subscribe, themeStore.getSnapshot, () => initialTheme)
}
