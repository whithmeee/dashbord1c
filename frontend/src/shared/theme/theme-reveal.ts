import { flushSync } from 'react-dom'

let revealing = false

function getClipPaths(button: HTMLElement) {
  const { left, top, width, height } = button.getBoundingClientRect()
  const { innerWidth, innerHeight } = window
  const x = left + width / 2
  const y = top + height / 2
  const radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y))
  const center = `${100 * x / innerWidth}% ${100 * y / innerHeight}%`
  const coverage = 100 * radius / (Math.hypot(innerWidth, innerHeight) / Math.SQRT2)
  return [`circle(0% at ${center})`, `circle(${coverage}% at ${center})`]
}

export async function revealTheme(button: HTMLElement, toggle: () => void) {
  if (revealing) return

  const root = document.documentElement
  if (
    window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
    typeof document.startViewTransition !== 'function' ||
    typeof root.animate !== 'function'
  ) {
    toggle()
    return
  }

  const clipPath = getClipPaths(button)
  let updated = false
  const update = () => {
    if (updated) return
    updated = true
    toggle()
  }

  revealing = true
  root.style.setProperty('--theme-reveal-start', clipPath[0])
  root.classList.add('theme-reveal')
  let transition: ViewTransition | undefined
  let animation: Animation | undefined
  try {
    transition = document.startViewTransition(() => flushSync(update))
    void transition.finished.catch(() => undefined)
    await transition.ready
    animation = root.animate({ clipPath }, {
      duration: 400,
      easing: 'ease-in-out',
      fill: 'forwards',
      pseudoElement: '::view-transition-new(root)',
    })
    await transition.finished
  } catch {
    transition?.skipTransition()
    update()
  } finally {
    animation?.cancel()
    root.classList.remove('theme-reveal')
    root.style.removeProperty('--theme-reveal-start')
    revealing = false
  }
}
