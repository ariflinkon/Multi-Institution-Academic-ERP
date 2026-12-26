import { useEffect, useState } from 'react'
import { APP, post, Refused, Silent } from '../lib/api'
import { role } from '../lib/me'
import { native, whatsapp } from '../lib/native'
import { query } from '../lib/route'
import { owner } from '../lib/signin'
import { keepLogin, wipe } from '../lib/store'
import type { Door, Row } from '../lib/types'
import { plain, t } from '../lib/words'
import { Field } from '../parts/form'
import { Icon } from '../parts/icons'
import { Btn, submit } from '../parts/ui'

const say = (e: unknown) => e instanceof Silent ? t('ইন্টারনেট নেই। সংযোগ দেখে আবার চেষ্টা করুন।') : e instanceof Refused ? e.message : t('কিছু একটা ঠিক হয়নি।')

/** The way in: an owner with the account of the website, everybody else with code, number and PIN. */
export function Entrance({ door, note, done }: { door: Door; note: string | null; done: () => Promise<void> }) {
  const b = door.brand, q = query()
  const [code, setCode] = useState(q.get('code') ?? localStorage.getItem('code') ?? ''), [who, setWho] = useState(''), [pin, setPin] = useState(''), [some, setSome] = useState<Row[] | null>(null)
  const [bad, setBad] = useState<string | null>(q.get('problem') ? t('সাইন ইন শেষ হয়নি। আবার চেষ্টা করুন।') : null), [busy, setBusy] = useState(false)
  async function go(member?: string) {
    setBusy(true); setBad(null)
    try {
      const r = await post('pin', { code: plain(code).toUpperCase().trim(), who: plain(who).trim(), pin: plain(pin).trim(), member })
      if (r.choose) { setSome(r.choose); return }
      await wipe(true)
      if (r.key) await keepLogin(r.key)
      localStorage.setItem('code', plain(code).toUpperCase().trim())
      await done()
    } catch (e) { setBad(say(e)) } finally { setBusy(false) }
  }
  return <main className="pinlock"><div className="doorbox">
    <img className="logo" src={b.pictures.logo ?? b.pictures.icon ?? b.pictures.mark} alt="" />
    <div><h1>{b.name}</h1><p className="mute">{t('হাজিরা, ফি, পরীক্ষা ও অভিভাবকের খবর এক জায়গায়।')}</p></div>
    {(note || bad) && <div className="warnbox bad" role="alert"><Icon name="warn" /><span>{bad ?? note}</span></div>}
    {some ? <div className="stack tight"><h2>{t('কোন পরিচয়ে ঢুকবেন?')}</h2>{some.map((m) => <Btn key={m.uuid} wide onClick={() => go(m.uuid)}>{m.name} ({role(m.role)})</Btn>)}<Btn kind="quiet" onClick={() => setSome(null)}>{t('পেছনে')}</Btn></div>
      : <form className="stack" onSubmit={submit(() => void go())}>
        <Field label={t('প্রতিষ্ঠানের কোড')} hint={t('অফিস থেকে পাওয়া স্লিপে লেখা আছে')}><input className="code" required maxLength={8} autoCapitalize="characters" autoComplete="organization" value={code} onChange={(e) => setCode(e.target.value)} /></Field>
        <Field label={t('মোবাইল নম্বর বা আইডি')}><input required inputMode="text" autoComplete="username" value={who} onChange={(e) => setWho(e.target.value)} /></Field>
        <Field label={t('পিন')}><input required type="password" inputMode="numeric" autoComplete="current-password" value={pin} onChange={(e) => setPin(e.target.value)} /></Field>
        <Btn type="submit" kind="main" busy={busy} wide>{t('ঢুকুন')}</Btn>
        <small>{t('পিন ভুলে গেলে প্রতিষ্ঠানের অফিসে বলুন, নতুন পিন দেবে।')}</small>
      </form>}
    <div className="stack tight"><p>{t('প্রতিষ্ঠানের মালিক? GeckoX অ্যাকাউন্টে ঢুকুন।')}</p><Btn wide icon="person" onClick={() => void owner()}>{t('মালিক হিসেবে ঢুকুন')}</Btn>
      {!APP && b.apk && <a className="btn quiet" href={b.apk}><Icon name="download" size={20} /><span>{t('অ্যান্ড্রয়েড অ্যাপ নামান')}</span></a>}
      {door.support?.support_whatsapp && <Btn kind="quiet" icon="message" onClick={() => void whatsapp(door.support.support_whatsapp, t('আমার সাহায্য দরকার।'))}>{t('সাহায্য নিন')}</Btn>}</div>
  </div></main>
}
/** The PIN of the slip works once; the next one is theirs. */
export function FirstPin({ done, old }: { done: () => Promise<void>; old?: boolean }) {
  const [a, setA] = useState(''), [b, setB] = useState(''), [c, setC] = useState(''), [bad, setBad] = useState<string | null>(null), [busy, setBusy] = useState(false)
  async function save() {
    const x = plain(a)
    if (!/^\d{4,8}$/.test(x)) return setBad(t('পিন ৪ থেকে ৮ সংখ্যার হতে হবে।'))
    if (x !== plain(b)) return setBad(t('দুইবার একই পিন লিখুন।'))
    setBusy(true); setBad(null)
    try { await post('session/pin', { pin: x, old: plain(c) || undefined }); await done() } catch (e) { setBad(say(e)) } finally { setBusy(false) }
  }
  const form = <form className="stack" onSubmit={submit(() => void save())}>
    {bad && <div className="warnbox bad" role="alert"><Icon name="warn" /><span>{bad}</span></div>}
    {old && <Field label={t('এখনকার পিন')}><input required type="password" inputMode="numeric" value={c} onChange={(e) => setC(e.target.value)} /></Field>}
    <Field label={t('নতুন পিন')} hint={t('৪ থেকে ৮ সংখ্যা। ১২৩৪ বা একই সংখ্যা বারবার নয়।')}><input required type="password" inputMode="numeric" autoComplete="new-password" value={a} onChange={(e) => setA(e.target.value)} /></Field>
    <Field label={t('আবার লিখুন')}><input required type="password" inputMode="numeric" autoComplete="new-password" value={b} onChange={(e) => setB(e.target.value)} /></Field>
    <Btn type="submit" kind="main" busy={busy} wide>{t('পিন সেভ করুন')}</Btn></form>
  return old ? form : <main className="pinlock"><div className="doorbox"><div><h1>{t('নিজের পিন ঠিক করুন')}</h1><p className="mute">{t('স্লিপের পিন অন্য কেউ দেখে থাকতে পারে। তাই প্রথমবার বদলাতে হয়।')}</p></div>{form}</div></main>
}
export function Lock({ name, open }: { name: string; open: () => void }) {
  const ask = async () => { if (await native.finger(t('অ্যাপ খুলুন'))) open() }
  useEffect(() => { void ask() }, []) // eslint-disable-line react-hooks/exhaustive-deps
  return <main className="pinlock"><div className="doorbox"><div className="empty"><Icon name="lock" size={44} /><h1>{name}</h1><Btn kind="main" onClick={() => void ask()}>{t('আঙুলের ছাপ দিয়ে খুলুন')}</Btn></div></div></main>
}
