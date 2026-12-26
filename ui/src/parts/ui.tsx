import { Component, createContext, useContext, useEffect, useId, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Refused, Silent } from '../lib/api'
import { back, to } from '../lib/route'
import { n, t, useLang } from '../lib/words'
import { Icon } from './icons'

// ------------------------------------------------------------------ small things
export function Btn({ icon, kind = 'plain', busy, small, wide, children, ...p }: { icon?: string; kind?: 'main' | 'plain' | 'quiet' | 'danger' | 'kin'; busy?: boolean; small?: boolean; wide?: boolean } & React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button type="button" {...p} disabled={p.disabled || busy} className={`btn ${kind}${small ? ' small' : ''}${wide ? ' wide' : ''}${children ? '' : ' only'} ${p.className ?? ''}`}>{busy ? <i className="spin" /> : icon && <Icon name={icon} size={20} />}{children && <span>{children}</span>}</button>
}
export const LinkBtn = ({ at, icon, kind = 'plain', small, children }: { at: string; icon?: string; kind?: string; small?: boolean; children?: ReactNode }) => <a {...to(at)} className={`btn ${kind}${small ? ' small' : ''}${children ? '' : ' only'}`}>{icon && <Icon name={icon} size={20} />}{children && <span>{children}</span>}</a>

/** A state is never told by colour alone. */
export const Mark = ({ is, children }: { is: 'good' | 'mid' | 'bad' | 'none'; children: ReactNode }) => <span className={`mark ${is}`}><Icon name={{ good: 'check', mid: 'late', bad: 'cross', none: 'minus' }[is]} size={14} />{children}</span>
export const Empty = ({ icon = 'paper', title, children }: { icon?: string; title: string; children?: ReactNode }) => <div className="empty"><Icon name={icon} size={40} /><p>{title}</p>{children && <div>{children}</div>}</div>
export const Loading = ({ lines = 6 }: { lines?: number }) => <div className="loading" role="status" aria-label={t('আসছে…')}>{Array.from({ length: lines }, (_, i) => <i key={i} style={{ width: `${92 - (i * 17) % 40}%` }} />)}</div>
export const Oops = ({ error, again }: { error: unknown; again?: () => void }) => <div className="empty oops"><Icon name={error instanceof Silent ? 'nocloud' : 'warn'} size={40} /><p>{error instanceof Silent ? t('ইন্টারনেট নেই। এই পাতাটি দেখতে সংযোগ লাগবে।') : error instanceof Refused ? error.message : t('কিছু একটা ঠিক হয়নি।')}</p>{again && <Btn icon="undo" onClick={again}>{t('আবার চেষ্টা করুন')}</Btn>}</div>
export const Person = ({ src, name, size = 40 }: { src?: string | null; name: string; size?: number }) => src ? <img className="face" src={src} alt="" width={size} height={size} /> : <span className="face" style={{ width: size, height: size, fontSize: size * .42 }} aria-hidden="true">{Array.from(name.replace(/^(মোঃ|মোছাঃ|মো\.|মুহাম্মদ|Md\.?)\s*/i, ''))[0] ?? '?'}</span>

/** A screen that breaks says so and leaves the menu alone. */
export class Guard extends Component<{ children: ReactNode }, { bad: unknown }> {
  state = { bad: null as unknown }
  static getDerivedStateFromError(bad: unknown) { return { bad } }
  render() { return this.state.bad ? <main className="page"><Empty icon="warn" title={t('এই পাতাটি দেখানো যাচ্ছে না। আপনার তথ্য ঠিক আছে।')}><Btn onClick={() => location.reload()}>{t('আবার খুলুন')}</Btn></Empty></main> : this.props.children }
}

// ------------------------------------------------------------------ the page
export function Page({ title, sub, up, actions, children, wide }: { title: ReactNode; sub?: ReactNode; up?: string; actions?: ReactNode; children: ReactNode; wide?: boolean }) {
  useLang()
  return <main className={`page${wide ? ' wide' : ''}`}>
    <header className="top">{up !== undefined && <button className="up" onClick={() => back(up || '/')} aria-label={t('পেছনে')}><Icon name="left" /></button>}<div className="name"><h1>{title}</h1>{sub && <p>{sub}</p>}</div>{actions && <div className="does">{actions}</div>}</header>
    {children}
  </main>
}
export const Part = ({ title, does, children, plain }: { title?: ReactNode; does?: ReactNode; children: ReactNode; plain?: boolean }) => <section className={plain ? 'part plain' : 'part'}>{(title || does) && <header><h2>{title}</h2>{does}</header>}{children}</section>
export function Tabs<T extends string>({ all, now, set }: { all: [T, string, number?][]; now: T; set: (x: T) => void }) {
  return <div className="tabs" role="tablist">{all.map(([id, name, count]) => <button key={id} role="tab" aria-selected={id === now} onClick={() => set(id)}>{name}{count ? <b>{n(count)}</b> : null}</button>)}</div>
}
export const Seg = <T extends string | number>({ all, now, set, label }: { all: [T, ReactNode][]; now: T | undefined; set: (x: T) => void; label?: string }) => <div className="seg" role="radiogroup" aria-label={label}>{all.map(([id, name]) => <button type="button" key={id} role="radio" aria-checked={id === now} onClick={() => set(id)}>{name}</button>)}</div>
export const Bar = ({ part, of, is = 'good' }: { part: number; of: number; is?: string }) => <span className={`bar ${is}`} role="img" aria-label={`${part}/${of}`}><i style={{ width: `${of ? Math.min(100, part / of * 100) : 0}%` }} /></span>
export function Search({ value, set, hint, go }: { value: string; set: (s: string) => void; hint?: string; go?: () => void }) {
  return <label className="search"><Icon name="search" size={20} /><input type="search" value={value} placeholder={hint ?? t('নাম, রোল বা মোবাইল')} onChange={(e) => set(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && go?.()} /></label>
}

/** A dense table on a desktop, lines on a phone. `m` says where a cell goes on a phone: 1 the name, 2 below it, 3 at the end; none: not shown there. */
export type Col<R> = { h: string; c: (r: R) => ReactNode; m?: 1 | 2 | 3; end?: boolean; w?: string }
export function Table<R extends { uuid?: string }>({ cols, rows, on, chosen, pick, now, foot, empty, most = 150 }: { cols: Col<R>[]; rows: R[]; on?: (r: R) => void; chosen?: Set<string>; pick?: (s: Set<string>) => void; now?: string | null; foot?: ReactNode[]; empty?: ReactNode; most?: number }) {
  const [show, setShow] = useState(most)
  const some = rows.slice(0, show)
  if (!rows.length) return <>{empty ?? <Empty title={t('এখানে এখনো কিছু নেই')} />}</>
  const flip = (id: string) => { const s = new Set(chosen); if (s.has(id)) s.delete(id); else s.add(id); pick!(s) }
  return <>
    <div className="table"><table>
      <thead><tr>{pick && <th className="tick"><input type="checkbox" aria-label={t('সব বাছুন')} checked={rows.length > 0 && rows.every((r) => chosen!.has(r.uuid!))} onChange={(e) => pick(new Set(e.target.checked ? rows.map((r) => r.uuid!) : []))} /></th>}{cols.map((c) => <th key={c.h} className={c.end ? 'end' : ''} style={{ width: c.w }}>{c.h}</th>)}</tr></thead>
      <tbody>{some.map((r, i) => <tr key={r.uuid ?? i} className={`${on ? 'can' : ''}${now && now === r.uuid ? ' now' : ''}`} tabIndex={on ? 0 : undefined} onClick={on && (() => on(r))} onKeyDown={on && ((e) => e.key === 'Enter' && on(r))}>
        {pick && <td className="tick" onClick={(e) => e.stopPropagation()}><input type="checkbox" aria-label={t('বাছুন')} checked={chosen!.has(r.uuid!)} onChange={() => flip(r.uuid!)} /></td>}
        {cols.map((c) => <td key={c.h} className={`${c.end ? 'end' : ''} m${c.m ?? 0}`} data-h={c.h}>{c.c(r)}</td>)}
      </tr>)}</tbody>
      {foot && <tfoot><tr>{pick && <td />}{foot.map((f, i) => <td key={i} className={cols[i]?.end ? 'end' : ''}>{f}</td>)}</tr></tfoot>}
    </table></div>
    {rows.length > show && <div className="morerows"><Btn onClick={() => setShow(show + 300)}>{t('আরও {0}টি দেখুন', n(rows.length - show))}</Btn></div>}
  </>
}

// ------------------------------------------------------------------ over the page
/** A form or details: from below on a phone, at the side on a desktop. */
export function Sheet({ title, close, children, foot, wide }: { title: ReactNode; close: () => void; children: ReactNode; foot?: ReactNode; wide?: boolean }) {
  const ref = useRef<HTMLDialogElement>(null)
  useEffect(() => { const d = ref.current!; d.showModal(); document.body.classList.add('still'); return () => { document.body.classList.remove('still'); d.close() } }, [])
  return <dialog ref={ref} className={`sheet${wide ? ' wide' : ''}`} onCancel={(e) => { e.preventDefault(); close() }} onMouseDown={(e) => e.target === ref.current && close()}>
    <div className="in"><header><h2>{title}</h2><button className="up" onClick={close} aria-label={t('বন্ধ করুন')}><Icon name="cross" /></button></header><div className="body">{children}</div>{foot && <footer>{foot}</footer>}</div>
  </dialog>
}

type Over = { say: (text: string, bad?: boolean) => void; ask: (text: string, yes?: string, danger?: boolean) => Promise<boolean>; tell: (text: string, label: string, value?: string, long?: boolean) => Promise<string | null> }
const OverIt = createContext<Over>({ say: () => {}, ask: async () => false, tell: async () => null })
export const useOver = () => useContext(OverIt)
export function OverAll({ children }: { children: ReactNode }) {
  const [toast, setToast] = useState<{ text: string; bad: boolean; n: number } | null>(null)
  const [box, setBox] = useState<{ text: string; yes?: string; danger?: boolean; label?: string; value?: string; long?: boolean; done: (x: string | null) => void } | null>(null)
  const [word, setWord] = useState('')
  useEffect(() => { if (!toast) return; const x = setTimeout(() => setToast(null), toast.bad ? 7000 : 3200); return () => clearTimeout(x) }, [toast])
  const over = useRef<Over>({
    say: (text, bad = false) => setToast({ text, bad, n: Date.now() }),
    ask: (text, yes, danger) => new Promise((ok) => setBox({ text, yes, danger, done: (x) => { setBox(null); ok(x !== null) } })),
    tell: (text, label, value = '', long) => new Promise((ok) => { setWord(value); setBox({ text, label, value, long, done: (x) => { setBox(null); ok(x) } }) }),
  }).current
  return <OverIt.Provider value={over}>{children}
    {box && <Ask box={box} word={word} setWord={setWord} />}
    {toast && <div className={`toast${toast.bad ? ' bad' : ''}`} role={toast.bad ? 'alert' : 'status'} popover="manual" ref={(e) => { e?.isConnected && !e.matches(':popover-open') && e.showPopover?.() }} key={toast.n}><Icon name={toast.bad ? 'warn' : 'check'} size={20} /><span>{toast.text}</span></div>}
  </OverIt.Provider>
}
function Ask({ box, word, setWord }: { box: { text: string; yes?: string; danger?: boolean; label?: string; long?: boolean; done: (x: string | null) => void }; word: string; setWord: (s: string) => void }) {
  const ref = useRef<HTMLDialogElement>(null), id = useId()
  useEffect(() => { ref.current!.showModal() }, [])
  return <dialog ref={ref} className="ask" onCancel={(e) => { e.preventDefault(); box.done(null) }}><form onSubmit={(e) => { e.preventDefault(); box.done(box.label ? word.trim() : 'yes') }}>
    <p>{box.text}</p>{box.label && <label htmlFor={id}>{box.label}{box.long ? <textarea id={id} autoFocus required rows={3} value={word} onChange={(e) => setWord(e.target.value)} /> : <input id={id} autoFocus required value={word} onChange={(e) => setWord(e.target.value)} />}</label>}
    <footer><Btn onClick={() => box.done(null)}>{t('না, থাক')}</Btn><Btn type="submit" kind={box.danger ? 'danger' : 'main'}>{box.yes ?? t('হ্যাঁ, করুন')}</Btn></footer>
  </form></dialog>
}

/** Does something and tells how it went. When the server asks "really?", the person is asked and it goes again with yes. */
export function useDo() {
  const { say, ask } = useOver()
  const [busy, setBusy] = useState(false)
  async function run<T>(what: (more?: { sure: true }) => Promise<T>, good?: string | ((r: T) => string)): Promise<T | null> {
    setBusy(true)
    try {
      let r: T
      try { r = await what() } catch (e) { if (!(e instanceof Refused && e.ask)) throw e; if (!(await ask(e.message))) return null; r = await what({ sure: true }) }
      const later = (r as { later?: boolean } | null)?.later, waits = typeof (r as { waiting?: unknown } | null)?.waiting === 'string'
      if (waits) say(t('অনুমোদনের জন্য পাঠানো হয়েছে'))
      else if (good) say((typeof good === 'function' ? good(r) : good) + (later ? ` ${t('(ফোনে জমা, নেট এলে যাবে)')}` : ''))
      return r
    } catch (e) { say(e instanceof Error && !(e instanceof Silent) ? e.message : t('ইন্টারনেট নেই। সংযোগ দেখে আবার চেষ্টা করুন।'), true); return null } finally { setBusy(false) }
  }
  return { run, busy }
}
/** Something that is asked from the server for one page. */
export function useAsk<T>(what: () => Promise<T>, when: unknown[]) {
  const [got, set] = useState<{ data?: T; error?: unknown }>({}), [turn, again] = useState(0)
  useEffect(() => { let on = true; set((g) => ({ data: g.data })); what().then((data) => on && set({ data }), (error) => on && set({ error })); return () => { on = false } }, [...when, turn]) // eslint-disable-line react-hooks/exhaustive-deps
  return { ...got, again: () => again((x) => x + 1) }
}
export const Asked = <T,>({ of, children, lines }: { of: { data?: T; error?: unknown; again: () => void }; children: (d: T) => ReactNode; lines?: number }) => of.data !== undefined ? <>{children(of.data)}</> : of.error ? <Oops error={of.error} again={of.again} /> : <Loading lines={lines} />
export const submit = (f: () => void) => (e: FormEvent) => { e.preventDefault(); f() }
