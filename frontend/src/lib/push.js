/*
 * Notifications while FitSync is closed (Web Push). Each browser is turned on
 * or off separately; the service worker (public/sw.js) shows the messages.
 */
import { useSyncExternalStore } from 'react'
import api from '../services/api'
import { isApple, isInstalled } from './install'

const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
const listeners = new Set()

const initial = () => {
  // On iPhone and iPad only an app on the home screen can receive notifications.
  if (!supported) return isApple() && !isInstalled() ? 'ios' : 'unsupported'
  return Notification.permission === 'denied' ? 'denied' : 'checking'
}
let state = initial()

const set = (value) => {
  state = value
  listeners.forEach((fn) => fn())
}

/** 'checking' | 'on' | 'off' | 'denied' | 'ios' (add to the home screen first) | 'unsupported' */
export function usePush() {
  return useSyncExternalStore(
    (fn) => {
      listeners.add(fn)
      return () => listeners.delete(fn)
    },
    () => state,
  )
}

export const pushIsOn = () => state === 'on'

const toBytes = (text) => Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0))
const sameKey = (buffer, bytes) => {
  const a = new Uint8Array(buffer || [])
  return a.length === bytes.length && a.every((b, i) => b === bytes[i])
}

async function connect({ create }) {
  const { pushManager } = await navigator.serviceWorker.ready
  let subscription = await pushManager.getSubscription()
  if (!subscription && !create) return false

  const key = toBytes((await api.get('/push/key')).data.key)
  // The server has a new key (for example after its data was replaced): start again.
  if (subscription && !sameKey(subscription.options.applicationServerKey, key)) {
    await subscription.unsubscribe()
    subscription = null
  }
  subscription ||= await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key })
  const { endpoint, keys } = subscription.toJSON()
  await api.put('/push/subscription', { endpoint, keys })
  return true
}

/** At every start: tell the server that this browser (still) belongs to this account. */
export async function syncPush() {
  if (!supported) return
  if (Notification.permission === 'denied') return set('denied')
  if (Notification.permission === 'default') return set('off')
  try {
    set((await connect({ create: false })) ? 'on' : 'off')
  } catch {
    // Offline: what the browser knows is still true.
    const { pushManager } = await navigator.serviceWorker.ready
    set((await pushManager.getSubscription()) ? 'on' : 'off')
  }
}

/** Call from a tap. Returns true when notifications are on. */
export async function turnPushOn() {
  const permission = await Notification.requestPermission()
  if (permission !== 'granted') {
    set(permission === 'denied' ? 'denied' : 'off')
    return false
  }
  await connect({ create: true })
  set('on')
  return true
}

export async function turnPushOff() {
  const { pushManager } = await navigator.serviceWorker.ready
  const subscription = await pushManager.getSubscription()
  if (subscription) {
    await subscription.unsubscribe() // first: this works without the server
    await api.delete('/push/subscription', { data: { endpoint: subscription.endpoint } }).catch(() => {})
  }
  set('off')
}

/** Signed out without reaching the server: stop on this side, so the next person sees nothing private. */
export async function dropPush() {
  if (!supported) return
  const registration = await navigator.serviceWorker.getRegistration()
  await (await registration?.pushManager.getSubscription())?.unsubscribe()
}
