import type { Theme } from './theme-store'

export const themeStorageKey = 'osminog.theme'

export function readTheme(browser: Window): Theme {
  try {
    return browser.localStorage.getItem(themeStorageKey) === 'dark' ? 'dark' : 'light'
  } catch {
    return 'light'
  }
}

export function applyTheme(theme: Theme, root: HTMLElement, browser: Window) {
  root.classList.toggle('dark', theme === 'dark')
  root.style.colorScheme = theme
  try {
    browser.localStorage.setItem(themeStorageKey, theme)
  } catch {
    return
  }
}
