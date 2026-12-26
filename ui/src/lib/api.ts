import { language } from './words'

declare const __APP__: boolean
export const APP = __APP__
const page = (window as unknown as { ACADEMY?: { root: string; site: string | null } }).ACADEMY
/** Where the server is: beside the page in a browser, the address in .env.app inside the phone app. */
export const ROOT = APP ? (import.meta.env.VITE_BASE as string).replace(/\/$/, '') : (page?.root ?? '').replace(/\/$/, '')
/** The path of the page itself: /academy in a browser, nothing in the app or under the own domain of an institute. */
export const HERE = APP ? '' : new URL(ROOT || location.origin, location.href).origin === location.origin ? new URL(ROOT || '/', location.href).pathname.replace(/\/$/, '') : ''
export const SITE = page?.site ?? null

export class Refused extends Error {
  code: string; ask: boolean; status: number
  constructor(public body: { code?: string; bn?: string; en?: string; ask?: boolean; message?: string }, status: number) {
    super((language() === 'bn' ? body.bn : body.en ?? body.bn) ?? body.message ?? 'Error')
    this.code = body.code ?? 'ERROR'; this.ask = body.ask ?? false; this.status = status
  }
}
/** There is no internet, or the server is silent. */
export class Silent extends Error {}

let key: string | null = null
export const useKey = (k: string | null) => { key = k }
let out: () => void = () => {}
export const onSignedOut = (f: () => void) => { out = f }

const head = (): Record<string, string> => ({ Accept: 'application/json', 'X-Academy': '1', ...(APP ? { 'X-Academy-App': '1' } : {}), ...(key ? { Authorization: `Bearer ${key}` } : {}) })

async function call(method: string, path: string, body?: unknown, wait = 25000): Promise<Response> {
  const form = body instanceof FormData
  let r: Response
  try {
    r = await fetch(`${ROOT}/api/${path}`, { method, credentials: APP ? 'omit' : 'same-origin', headers: { ...head(), ...(body && !form ? { 'Content-Type': 'application/json' } : {}) }, body: form ? body : body ? JSON.stringify(body) : undefined, signal: AbortSignal.timeout(form ? 120000 : wait) })
  } catch { throw new Silent('offline') }
  if (r.ok) return r
  if (r.status >= 502 && r.status <= 504) throw new Silent('busy')
  const e = await r.json().catch(() => ({}))
  const no = new Refused(e.error ?? e, r.status)
  if (no.code === 'SIGNED_OUT') out()
  throw no
}
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const get = async (path: string, wait?: number): Promise<any> => (await call('GET', path, undefined, wait)).json()
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const post = async (path: string, body?: unknown, wait?: number): Promise<any> => (await call('POST', path, body ?? {}, wait)).json()
export const blob = async (path: string): Promise<Blob> => (await call('GET', path)).blob()
