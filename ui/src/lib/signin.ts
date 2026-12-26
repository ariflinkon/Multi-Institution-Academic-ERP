import { native } from './native'
import { get, post, ROOT, APP } from './api'
import { kept_, keep, keepLogin } from './store'

const url64 = (b: ArrayBuffer | Uint8Array) => btoa(String.fromCharCode(...new Uint8Array(b as ArrayBuffer))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
/** The owner signs in on the website of GeckoX. The app opens the browser and gets a code back that only it can use. */
export async function owner(as?: number) {
  if (!APP) { location.href = `${ROOT}/login${as ? `?as=${as}` : ''}`; return }
  const secret = url64(crypto.getRandomValues(new Uint8Array(32)))
  await keep('secret', secret)
  await native.open(`${ROOT}/login?app=${url64(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(secret)))}`)
}
/** The browser came back to the app: net.geckox.academy://in?code=… */
export async function cameBack(link: string): Promise<boolean> {
  const q = new URLSearchParams(link.split('?')[1] ?? '')
  const code = q.get('code'), secret = await kept_<string>('secret')
  if (!code || !secret) return false
  const r = await post('enter', { code, secret })
  await keepLogin(r.key)
  return true
}
/** Notifications of the browser. The phone app has its own way (native.news). */
export async function listen(key: string): Promise<boolean> {
  if (APP || !('serviceWorker' in navigator) || !('PushManager' in window)) return false
  if (await Notification.requestPermission() !== 'granted') return false
  const r = await navigator.serviceWorker.ready
  const raw = Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0))
  const s = (await r.pushManager.getSubscription()) ?? (await r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: raw }))
  await keep('push', (await post('session/listen', s.toJSON())).hash)
  return true
}
export const door = () => get('door', 12000)
