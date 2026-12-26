import { useState } from 'react'
import { enrolled, groupName, inGroup, role, useMe, type On } from '../lib/me'
import { cardsPage, certificatePage, pinsPage } from '../lib/papers'
import { print } from '../lib/print'
import { query } from '../lib/route'
import { act, all, one, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { day, n, t } from '../lib/words'
import { Area, Field, GroupPick, Select, StudentPick, Yes } from '../parts/form'
import { Icon } from '../parts/icons'
import { Bar, Btn, Empty, Mark, Page, Part, Search, Seg, Sheet, Table, Tabs, useDo, useOver } from '../parts/ui'

const CARDS: [string, string][] = [['board', 'বোর্ড'], ['plain', 'সাদা'], ['tall', 'লম্বা']]
/** Certificates that can be checked by their QR, identity cards and slips with the first PIN. */
export function Documents() {
  const q = query(), { me } = useMe(), [tab, setTab] = useState(q.get('tab') ?? 'make'), docs = all('documents')
  return <Page title={t('সনদ, কার্ড ও পিন')}><Tabs now={tab} set={setTab} all={[['make', t('সনদ তৈরি')], ['cards', t('আইডি কার্ড')], ['pins', t('পিনের স্লিপ')], ['all', t('দেওয়া সনদ'), 0]]} />{tab === 'make' && <Make />}{tab === 'cards' && <Cards />}{tab === 'pins' && <Pins />}{tab === 'all' && <Given docs={docs} names={me.papers ?? {}} />}</Page>
}
function Make() {
  const q = query(), { me, has } = useMe(), names = me.papers ?? {}, [type, setType] = useState(q.get('type') ?? 'proof'), [group, setGroup] = useState(q.get('group') ?? ''), [who, setWho] = useState<string[]>(q.get('students')?.split(',') ?? (q.get('student') ? [q.get('student')!] : q.get('group') ? inGroup(q.get('group')!, ['active', 'done']).map((x) => x.s.uuid) : [])), [text, setText] = useState(''), [at, setAt] = useState<number | null>(null), { run, busy } = useDo(), { ask } = useOver()
  async function make() {
    if (type === 'tc' && !await ask(t('ছাড়পত্র দিলে {0} জনের সব ভর্তি শেষ হবে এবং প্রাক্তন তালিকায় যাবে। দেবেন?', n(who.length)), t('ছাড়পত্র দিন'), true)) return
    const ids: string[] = []
    for (const [i, s] of who.entries()) { setAt(i); const id = uuid(); if (!await run((x) => act('document.make', { uuid: id, type, student: s, text: text || null, group: group || null, ...x }))) { setAt(null); return } ids.push(id) }
    setAt(null)
    await run(async () => { const list = await waitFor(ids); await print(await certificatePage(me, list, names), me.letters); return true }, t('{0}টি তৈরি হয়েছে', n(ids.length)))
    setWho([])
  }
  return <Part><Field label={t('কী সনদ')}><Select value={type} set={setType} all={Object.entries(names).filter(([k]) => (k !== 'hifz' || has('hifz')) && (k !== 'course' || has('batches'))).map(([k, v]) => [k, t(v)])} /></Field><Field label={t('কাদের জন্য')} need><StudentPick many value={who} set={setWho} /></Field>{who.length > 0 && <Field label={t('কোন {group} লেখা থাকবে')}><Select value={group} set={setGroup} none={t('এখনকার {group}')} all={[...new Map(who.flatMap((s) => enrolled(s, ['active', 'paused', 'done', 'left'])).map((x) => [x.g.uuid, groupName(x.g)])).entries()]} /></Field>}<Field label={t('নিজের লেখা')} hint={t('খালি রাখলে সনদের প্রচলিত লেখা নিজে থেকে বসবে')}><Area rows={3} value={text} set={setText} /></Field>{at !== null && <Bar part={at} of={who.length} is="main" />}<Btn kind="main" icon="print" busy={busy || at !== null} disabled={!who.length} onClick={() => void make()}>{t('তৈরি ও প্রিন্ট')}</Btn><small>{t('প্রতিটিতে নম্বর ও QR থাকে। QR স্ক্যান করলে আসল কি না দেখা যায়।')}</small></Part>
}
/** The new papers come back with the next rows of the server. */
async function waitFor(ids: string[]) { const { pull } = await import('../lib/store'); for (let i = 0; i < 6; i++) { const list = ids.map((x) => one('documents', x)).filter(Boolean) as Row[]; if (list.length === ids.length) return list; await pull(); await new Promise((ok) => setTimeout(ok, 500)) } throw new Error(t('সনদ তৈরি হয়েছে। "দেওয়া সনদ" থেকে প্রিন্ট করুন।')) }
function Given({ docs, names }: { docs: Row[]; names: Record<string, string> }) {
  const { me, can } = useMe(), [q, setQ] = useState(''), [now, setNow] = useState<Row | null>(null), { run, busy } = useDo(), { tell } = useOver(), rows = docs.filter((d) => !q || d.data.name.includes(q) || d.no.includes(q.toUpperCase())).sort((a, b) => b.rev - a.rev), cur = now && one('documents', now.uuid)
  return <><Search value={q} set={setQ} hint={t('নাম বা সনদ নম্বর')} /><Table rows={rows} on={setNow} empty={<Empty icon="receipt" title={t('এখনো কোনো সনদ দেওয়া হয়নি')} />} cols={[{ h: t('নাম'), m: 1, c: (d) => d.data.name }, { h: t('সনদ'), m: 2, c: (d) => `${t(names[d.type] ?? d.type)} · ${n(d.no)}` }, { h: t('তারিখ'), m: 3, c: (d) => day(d.day) }, { h: '', c: (d) => d.cancelled ? <Mark is="bad">{t('বাতিল')}</Mark> : '' }]} />{cur && <Sheet title={cur.data.name} close={() => setNow(null)} foot={<><Btn kind="main" icon="print" busy={busy} onClick={() => run(async () => print(await certificatePage(me, [cur], names), me.letters))}>{t('আবার প্রিন্ট')}</Btn>{can('approve') && !cur.cancelled && <Btn kind="danger" busy={busy} onClick={async () => { const reason = await tell(t('সনদটি কেন বাতিল?'), t('কারণ')); if (reason) await run(() => act('document.cancel', { document: cur.uuid, reason }), t('বাতিল হয়েছে, QR স্ক্যান করলেও তা দেখাবে')) }}>{t('বাতিল করুন')}</Btn>}</>}><p>{t(names[cur.type])} · {n(cur.no)} · {day(cur.day)}</p>{cur.cancelled && <p className="bad">{t('বাতিল')}: {cur.cancelled}</p>}</Sheet>}</>
}
function Cards() {
  const m = useMe(), { me, set } = m, [group, setGroup] = useState(query().get('group') ?? ''), one1 = query().get('student'), [who, setWho] = useState<string[]>(one1 ? [one1] : []), [design, setDesign] = useState<string>(set.card_design ?? 'board'), { run, busy } = useDo(), list: On[] = group ? inGroup(group, ['active']) : who.flatMap((u) => enrolled(u).slice(0, 1)), bare = list.filter((x) => !x.s.photo).length
  return <Part><Field label={t('কোন {group}')}><GroupPick value={group} set={setGroup} none={t('নিচে বাছা {student}')} /></Field>{!group && <Field label={t('কাদের')}><StudentPick many value={who} set={setWho} /></Field>}<div className="field"><span>{t('ডিজাইন')}</span><Seg now={design} set={setDesign} all={CARDS.map(([k, v]) => [k, t(v)])} /></div>{bare > 0 && <p className="mute">{t('{0} জনের ছবি নেই, নামের প্রথম অক্ষর আসবে।', n(bare))}</p>}<Btn kind="main" icon="print" busy={busy} disabled={!list.length} onClick={() => run(async () => print(await cardsPage(me, list, design, getComputedStyle(document.documentElement).getPropertyValue('--main').trim()), me.letters))}>{t('{0}টি কার্ড প্রিন্ট', n(list.length))}</Btn><small>{t('কার্ডের QR দিয়ে হাজিরা, ফি ও হস্তান্তর হয়।')}</small></Part>
}
function Pins() {
  const { me, can } = useMe(), kid = query().get('student'), fam = one('students', kid)?.family, [group, setGroup] = useState(''), [fresh, setFresh] = useState(true), { run, busy } = useDo(), { ask } = useOver(), some = all('guardians').filter((g) => fam && (g.family === fam || g.student === kid))
  async function make(d: Row) { if (!d.only_new && !await ask(t('আগের পিন বন্ধ হয়ে নতুন পিন হবে। ঠিক আছে?'))) return; await run(async () => { const r = await act('pins.make', d); if (r.slips.length) await print(await pinsPage(me, r.slips, r.code), me.letters); return r }, (r) => r.slips.length ? t('{0}টি স্লিপ তৈরি হয়েছে', n(r.slips.length)) : t('সবার পিন আগেই আছে')) }
  return <>{some.length > 0 && <Part title={one('students', kid)?.name}><ul className="lines">{some.map((g) => <li key={g.uuid}><div className="line"><span><b>{g.name}</b><small>{role(g.role)} · {n(g.phone)}</small></span><Btn small icon="lock" busy={busy} onClick={() => make({ members: [g.uuid] })}>{t('নতুন পিন')}</Btn></div></li>)}</ul></Part>}{can('students') && <Part title={t('পুরো {group}-এর অভিভাবক')}><GroupPick value={group} set={setGroup} aria-label={t('{group}')} /><Yes value={fresh} set={setFresh}>{t('শুধু যাদের পিন নেই')}</Yes><Btn kind="main" icon="print" busy={busy} disabled={!group} onClick={() => make({ group, only_new: fresh })}>{t('স্লিপ তৈরি ও প্রিন্ট')}</Btn></Part>}<div className="warnbox"><Icon name="lock" /><span>{t('পিন একবারই দেখা যায়। স্লিপ হাতে হাতে দিন। প্রথমবার ঢুকে নিজের পিন ঠিক করতে হবে।')}</span></div></>
}
