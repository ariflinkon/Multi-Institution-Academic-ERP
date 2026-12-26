import { useSyncExternalStore, type MouseEvent } from 'react'
import { HERE, SITE } from './api'

const heard = new Set<() => void>()
const ring = () => heard.forEach((f) => f())
window.addEventListener('popstate', ring)
export const path = () => { const p = location.pathname.startsWith(HERE) ? location.pathname.slice(HERE.length) : location.pathname; return p === '' || p === '/index.html' ? '/' : p }
export const query = () => new URLSearchParams(location.search)
export const usePath = () => useSyncExternalStore((f) => { heard.add(f); return () => { heard.delete(f) } }, () => path() + location.search)
export function go(to: string, replace = false) {
  if (to === path() + location.search) return
  history[replace ? 'replaceState' : 'pushState']({ from: true }, '', HERE + to)
  ring()
  scrollTo(0, 0)
}
/** Back inside the app; when somebody came straight here, to the page above. */
export const back = (above = '/') => { if (history.state?.from) history.back(); else go(above, true) }
export const to = (path: string) => ({ href: HERE + path, onClick: (e: MouseEvent) => { if (!e.metaKey && !e.ctrlKey && !e.shiftKey && e.button === 0) { e.preventDefault(); go(path) } } })
export const onSite = SITE !== null
