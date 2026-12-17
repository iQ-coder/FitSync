/* "Install app": puts FitSync on the home screen or desktop, opening full screen. */
import { useSyncExternalStore } from 'react'

let prompt = null
const listeners = new Set()
const set = (value) => {
  prompt = value
  listeners.forEach((fn) => fn())
}

// Chrome and Edge offer the install once, early: it is kept until the user taps the button.
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault()
  set(e)
})
window.addEventListener('appinstalled', () => set(null))

export const isInstalled = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true
// iPads report themselves as a Mac with a touch screen.
export const isApple = () => /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)

/** state: 'installed' | 'ready' (button works) | 'ios' (by hand, from Safari) | 'unavailable' */
export function useInstall() {
  const event = useSyncExternalStore(
    (fn) => {
      listeners.add(fn)
      return () => listeners.delete(fn)
    },
    () => prompt,
  )
  const state = isInstalled() ? 'installed' : event ? 'ready' : isApple() ? 'ios' : 'unavailable'
  const install = async () => {
    if (!event) return
    event.prompt()
    await event.userChoice
    set(null) // the browser allows one use per offer
  }
  return { state, install }
}
