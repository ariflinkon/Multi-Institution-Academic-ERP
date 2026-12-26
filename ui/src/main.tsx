import { StrictMode, lazy, Suspense, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import './app.css'
import { APP, HERE, onSignedOut, ROOT, SITE, Silent } from './lib/api'
import { dropFiles } from './lib/files'
import { MeIt } from './lib/me'
import { native } from './lib/native'
import { go, path, usePath } from './lib/route'
import { cameBack, door as ask } from './lib/signin'
import { flush, forStaff, fresh, keep, keepLogin, kept_, load, net, onRefused, pull, start, wipe } from './lib/store'
import { colours, letters, wear } from './lib/theme'
import type { Door, Me } from './lib/types'
import { ownWords, speak, t, type Lang } from './lib/words'
import { get } from './lib/api'
import { Loading, Oops, OverAll } from './parts/ui'
import { Entrance, FirstPin, Lock } from './screens/door'

const Shell = lazy(() => import('./screens/shell')), Family = lazy(() => import('./screens/family')), Public = lazy(() => import('./screens/public'))
export type Boot = Door & { silent?: boolean }

function App() {
  const now = usePath()
  const [door, setDoor] = useState<Boot | null>(null), [bad, setBad] = useState<unknown>(null), [open, setOpen] = useState(false)
  const [note, setNote] = useState<string | null>(null)
  const outside = SITE !== null || /^\/(s|r|v|m|c)\//.test(now)

  async function dress(d: Door) {
    const me = d.me
    letters(me?.letters ?? d.brand.letters)
    if (me) { wear(me, d.brand.colours.main); ownWords(me.institute.words); await speak((me.member.prefs.language ?? me.institute.settings.language ?? 'bn') as Lang) } else colours(d.brand.colours.main)
    document.title = me?.institute.name ?? d.brand.title
  }
  async function enter(d: Boot) {
    await dress(d)
    if (d.me) { forStaff(!['guardian', 'student'].includes(d.me.member.role)); await load(d.me) }
    setDoor(d)
    if (d.me && !d.silent) void flush()
  }
  async function reload() {
    try { const d: Door = await ask(); await keep('me', d); await enter(d) } catch (e) { if (!(e instanceof Silent)) throw e }
  }
  useEffect(() => { void (async () => {
    try {
      await start()
      if (outside) { setDoor({} as Boot); return }
      const kept = await kept_<Door>('me')
      try {
        const d: Door = await ask()
        await keep('me', d)
        if (!d.me && kept?.me) { await wipe(true); await keepLogin(null) }
        await enter(d)
      } catch (e) {
        // Without internet the app opens with what it knows.
        if (!(e instanceof Silent) || !kept) throw e
        net.on = false
        await enter({ ...kept, silent: true })
      }
    } catch (e) { setBad(e) } finally { if (APP) void import('@capacitor/splash-screen').then((s) => s.SplashScreen.hide()) }
  })() }, []) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    onSignedOut(() => { void (async () => { await wipe(true); await keepLogin(null); dropFiles(); if (APP) void native.news(ROOT, null); const d: Door = await ask().catch(() => ({ ...(door as Door), me: null })); await dress({ ...d, me: null }); setNote(t('আপনি এই ফোনে আর সাইন ইন করা নেই।')); setDoor({ ...d, me: null }) })() })
    onRefused(() => setNote(t('অফলাইনে করা একটি কাজ মেলেনি। "সংঘর্ষ" তালিকায় দেখুন।')))
  }, [door])

  // What changed elsewhere: a very small question every half minute while the page is looked at, slower in the background.
  const me = door?.me
  useEffect(() => {
    if (!me || door?.silent && !net.on) { /* still asks: the line may come back */ }
    if (!me) return
    let last: string | null = null
    const tick = async () => {
      if (document.hidden) return
      try { const p = await get('pulse', 8000); const seen = `${p.news}`; if (p.rev !== fresh() && !['guardian', 'student'].includes(me.member.role)) await pull(); else if (last !== null && last !== seen) await pull(); if (last !== seen) { last = seen; dispatchEvent(new CustomEvent('news', { detail: p.news })) } if (door?.silent) void reload(); else await flush() } catch { /* silent: tried again */ }
    }
    void tick()
    const i = setInterval(tick, 30000)
    document.addEventListener('visibilitychange', tick)
    return () => { clearInterval(i); document.removeEventListener('visibilitychange', tick) }
  }, [me?.member.uuid, me?.institute.uuid, door?.silent]) // eslint-disable-line react-hooks/exhaustive-deps

  // Only inside the phone app: links, the back button and the watcher for news.
  useEffect(() => {
    if (!APP) { if ('serviceWorker' in navigator && location.protocol === 'https:') void navigator.serviceWorker.register(`${HERE}/sw.js`, { scope: `${HERE}/` }); return }
    const off: (() => void)[] = []
    void import('@capacitor/app').then(async ({ App: Phone }) => {
      const come = async (url: string) => { if (url.includes('://in')) { if (await cameBack(url).catch(() => false)) await reload(); const { Browser } = await import('@capacitor/browser'); void Browser.close().catch(() => {}) } }
      const first = await Phone.getLaunchUrl(); if (first?.url) void come(first.url)
      off.push((await Phone.addListener('appUrlOpen', (e) => void come(e.url))).remove)
      off.push((await Phone.addListener('backButton', () => { const d = document.querySelector<HTMLDialogElement>('dialog[open]'); if (d) d.dispatchEvent(new Event('cancel', { cancelable: true })); else if (path() === '/') void Phone.minimizeApp(); else history.back() })).remove)
      const linked = async () => { const l = await native.link().catch(() => null); if (l) go(l) }
      void linked()
      off.push((await Phone.addListener('resume', () => void linked())).remove)
    })
    return () => off.forEach((f) => f())
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  if (bad) return <main className="page"><Oops error={bad} again={() => location.reload()} /></main>
  if (!door) return <main className="page"><Loading /></main>
  const wait = <main className="page"><Loading /></main>
  if (outside) return <Suspense fallback={wait}><Public /></Suspense>
  if (!me) return <Entrance door={door} note={note} done={reload} />
  if (me.member.new_pin) return <FirstPin done={reload} />
  const lock = APP && !open && localStorage.getItem('lock') === '1'
  if (lock) return <Lock name={me.institute.name} open={() => setOpen(true)} />
  return <MeIt.Provider value={{ me: me as Me, door, reload }}>{note && <div className="strip bad" role="alert">{note}<button onClick={() => setNote(null)}>{t('বুঝেছি')}</button></div>}<Suspense fallback={wait}>{['guardian', 'student'].includes(me.member.role) ? <Family /> : <Shell />}</Suspense></MeIt.Provider>
}
createRoot(document.getElementById('app')!).render(<StrictMode><OverAll><App /></OverAll></StrictMode>)
