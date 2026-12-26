import { useEffect, useMemo, useState } from 'react'
import { groupName, groups, inGroup, mine, slotsOn, staffName, useMe } from '../lib/me'
import { print } from '../lib/print'
import { registerPage } from '../lib/papers'
import { go, query } from '../lib/route'
import { act, all, by, one, records, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { addMonth, clock, day, dayName, hour, lastDay, month, n, plus, t, thisMonth, today, weekday } from '../lib/words'
import { Day, Field, GroupPick, Select, staff, Text, Time } from '../parts/form'
import { Icon } from '../parts/icons'
import { RecordForm as RecordLazy } from '../parts/recordform'
import { Scanner } from '../parts/scan'
import { Btn, Empty, LinkBtn, Mark, Page, Part, Seg, Sheet, Tabs, useDo, useOver } from '../parts/ui'

export const WAQT: Record<string, string> = { fajr: 'ফজর', zuhr: 'যোহর', asr: 'আসর', maghrib: 'মাগরিব', isha: 'এশা' }
export const MARKS: Record<string, [string, 'good' | 'mid' | 'bad' | 'none']> = { P: ['উপস্থিত', 'good'], A: ['অনুপস্থিত', 'bad'], L: ['দেরি', 'mid'], E: ['ছুটি', 'none'], G: ['আগে গেছে', 'none'] }
const leaveOn = (student: string, d: string) => records('leave').find((r) => r.data.student === student && r.state === 'yes' && r.data.from <= d && r.data.to >= d)
/** Whether a day is no school day for a group, and why. */
export function useOff() { const { set } = useMe(); return (d: string, g?: Row): string | null => { const h = records('holiday').find((r) => r.data.from <= d && r.data.to >= d) ?? records('closure').find((r) => r.data.from <= d && r.data.to >= d && g?.kind === 'batch'); if (h) return h.data.name ?? h.data.why; if (g?.times?.length) return g.times.some((x: Row) => +x.day === weekday(d)) ? null : t('ক্লাস নেই'); return (set.weekend ?? []).includes(weekday(d)) ? t('সাপ্তাহিক ছুটি') : null } }

export function Attendance({ id }: { id?: string }) {
  const m = useMe(), { me, can, has } = m, teacher = me.member.role === 'teacher', own = teacher ? mine(me.member.uuid) : groups(), [tab, setTab] = useState(query().get('tab') ?? (id ? 'take' : 'list'))
  const g = one('groups', id)
  if (id && g) return tab === 'month' ? <Register g={g} back={() => setTab('take')} /> : <Take g={g} month={() => setTab('month')} />
  const d = today(), sheets = all('sheets').filter((s) => s.day.slice(0, 10) === d && !s.slot), slots = slotsOn(weekday(d)), timed = own.filter((x) => x.times?.length), list = [...timed.filter((x) => slots.some((s) => s.group === x.uuid)), ...own.filter((x) => !x.times?.length)].filter((x, _, a) => inGroup(x.uuid).length || !a.some((y) => inGroup(y.uuid).length))
  return <Page title={t('হাজিরা')} sub={day(d)} actions={<><LinkBtn at="/scan" icon="scan">{t('QR স্ক্যান')}</LinkBtn>{can('students') && <LinkBtn at="/reports" icon="chart">{t('রিপোর্ট')}</LinkBtn>}</>}>
    <Tabs now={tab} set={setTab} all={[['list', t('{group} হাজিরা')], ['leave', t('ছুটির আবেদন'), records('leave').filter((r) => r.state === 'waiting').length], ...(has('staff') && can('staff') ? [['staff', t('স্টাফ')] as [string, string]] : []), ...(can('students') ? [['machine', t('হাজিরা মেশিন')] as [string, string]] : [])]} />
    {tab === 'list' && (list.length ? <Part><ul className="lines">{list.map((x) => { const s = sheets.find((y) => y.group === x.uuid), on = inGroup(x.uuid, ['active']), away = on.filter((o) => s?.marks[o.e.uuid]?.[0] === 'A').length; return <li key={x.uuid}><button onClick={() => go(`/attendance/${x.uuid}`)}><span><b>{groupName(x)}</b><small>{t('{0} জন', n(on.length))}{x.teacher && ` · ${staffName(x.teacher)}`}</small></span>{s ? <Mark is={away ? 'bad' : 'good'}>{away ? t('{0} জন আসেনি', n(away)) : t('সবাই এসেছে')}</Mark> : <Mark is="none">{t('বাকি')}</Mark>}<Icon name="right" /></button></li> })}</ul></Part> : <Empty icon="register" title={t('আজ কোনো {group} নেই')} />)}
    {tab === 'leave' && <Leaves />}{tab === 'staff' && <StaffDays />}{tab === 'machine' && <Machine />}
  </Page>
}

/** One class in half a minute: everybody is there, and only those who did not come are touched. */
function Take({ g, month: toMonth }: { g: Row; month: () => void }) {
  const { has, set, is } = useMe(), off = useOff(), [d, setDay] = useState(today()), [slot, setSlot] = useState(''), people = useMemo(() => inGroup(g.uuid, ['active']), [g.uuid, all('enrolments'), all('students')]) // eslint-disable-line react-hooks/exhaustive-deps
  const sheet = all('sheets').find((s) => s.group === g.uuid && s.day.slice(0, 10) === d && (s.slot ?? '') === slot), [marks, setMarks] = useState<Record<string, Row>>({}), [one1, setOne] = useState<Row | null>(null), { run, busy } = useDo()
  const waqts = is('madrasa') && has('waqt') ? (set.waqts as string[]) : []
  useEffect(() => setMarks({}), [d, slot])
  const now = (e: string, s: string): Row => marks[e] ?? sheet?.marks[e] ?? (leaveOn(s, d) ? ['E', null, leaveOn(s, d)!.data.why] : ['P'])
  const put = (e: string, x: Row) => setMarks((o) => ({ ...o, [e]: x })), count = (k: string) => people.filter((p) => now(p.e.uuid, p.s.uuid)[0] === k).length, why = off(d, g)
  async function save() {
    const x = Object.fromEntries(people.filter((p) => !sheet || marks[p.e.uuid] || !sheet.marks[p.e.uuid]).map((p) => [p.e.uuid, now(p.e.uuid, p.s.uuid).slice(0, 3)]))
    if (await run(() => act('sheet.mark', { uuid: uuid(), group: g.uuid, day: d, slot, marks: x }), t('হাজিরা সেভ হয়েছে'))) setMarks({})
  }
  return <Page title={groupName(g)} sub={t('হাজিরা')} up="/attendance" actions={<Btn icon="grid" onClick={toMonth}>{t('মাসের খাতা')}</Btn>}>
    <div className="row"><Day value={d} max={today()} set={(x) => x && setDay(x)} aria-label={t('তারিখ')} style={{ width: 'auto' }} />{waqts.length > 0 && <Seg label={t('ওয়াক্ত')} now={slot} set={setSlot} all={[['', t('ক্লাস')], ...waqts.map((x) => [x, t(WAQT[x])] as [string, string])]} />}</div>
    {why && !slot && <div className="warnbox"><Icon name="info" /><span>{t('এই দিন ছুটি')}: {why}</span></div>}
    {!people.length ? <Empty icon="people" title={t('এই {group}-এ এখনো কেউ ভর্তি হয়নি')}><LinkBtn at="/join" icon="plus">{t('ভর্তি করুন')}</LinkBtn></Empty> : <>
      <p className="mute">{sheet ? t('হাজিরা আগে নেওয়া হয়েছে। চাপ দিয়ে বদলানো যায়।') : t('সবাই উপস্থিত ধরা আছে। যে আসেনি শুধু তার নামে চাপুন।')}</p>
      <div className="roll">{people.map(({ e, s }) => { const x = now(e.uuid, s.uuid), [name, kind] = MARKS[x[0]]; return <button key={e.uuid} className={x[0]} aria-label={`${s.name}: ${t(name)}`} onClick={() => put(e.uuid, x[0] === 'P' ? ['A'] : ['P'])} onContextMenu={(ev) => { ev.preventDefault(); setOne({ e, s, x }) }}><i>{n(e.roll) || '·'}</i><span>{s.name}{(x[1] || x[2]) && <small>{[hour(x[1]), x[2]].filter(Boolean).join(' · ')}</small>}</span><Mark is={kind}>{t(name)}</Mark></button> })}</div>
      <div className="stick"><span className="grow"><b>{t('উপস্থিত {0}', n(count('P') + count('L') + count('G')))}</b> · <b className="bad">{t('অনুপস্থিত {0}', n(count('A')))}</b>{count('E') > 0 && ` · ${t('ছুটি {0}', n(count('E')))}`}</span><Btn icon="late" onClick={() => setOne({})}>{t('দেরি বা ছুটি')}</Btn><Btn kind="main" icon="check" busy={busy} onClick={save}>{sheet ? t('আবার সেভ') : t('সেভ করুন')}</Btn></div></>}
    {one1 && <More one={one1} people={people} close={() => setOne(null)} put={(e, x) => { put(e, x); setOne(null) }} />}
  </Page>
}
function More({ one: o, people, close, put }: { one: Row; people: { e: Row; s: Row }[]; close: () => void; put: (e: string, x: Row) => void }) {
  const [who, setWho] = useState<string>(o.e?.uuid ?? ''), [k, setK] = useState('L'), [at, setAt] = useState(clock()), [why, setWhy] = useState(o.x?.[2] ?? '')
  return <Sheet title={o.s?.name ?? t('দেরি, ছুটি বা আগে চলে যাওয়া')} close={close} foot={<Btn kind="main" disabled={!who} onClick={() => put(who, [k, k === 'L' || k === 'G' ? at : null, why || null])}>{t('ঠিক আছে')}</Btn>}>{!o.e && <Field label={t('{student}')}><Select value={who} set={setWho} none={t('বাছুন')} all={people.map((p) => [p.e.uuid, `${n(p.e.roll)} ${p.s.name}`])} /></Field>}<Seg now={k} set={setK} all={(['L', 'E', 'G', 'A', 'P'] as const).map((x) => [x as string, t(MARKS[x][0])])} />{(k === 'L' || k === 'G') && <Field label={t('কখন')}><Time value={at} set={setAt} /></Field>}<Field label={t('কারণ')}><Text value={why} set={setWhy} maxLength={120} /></Field></Sheet>
}

/** The register as it lies on the table: names at the left, the days of the month at the right, one tap for a tick. */
function Register({ g, back }: { g: Row; back: () => void }) {
  const { me, set } = useMe(), off = useOff(), [m, setMonth] = useState(thisMonth()), people = inGroup(g.uuid, ['active', 'paused']), days = Array.from({ length: lastDay(m) }, (_, i) => `${m}-${String(i + 1).padStart(2, '0')}`), sheets = new Map(all('sheets').filter((s) => s.group === g.uuid && !s.slot && s.day.startsWith(m)).map((s) => [s.day.slice(0, 10), s])), { run } = useDo(), { say } = useOver()
  const mark = (e: string, d: string): string | null => sheets.get(d)?.marks[e]?.[0] ?? null, least = +set.present_needed
  async function tap(e: string, d: string) { if (d > today()) { say(t('আগামী দিনের হাজিরা দেওয়া যায় না।'), true); return } const x = mark(e, d); await run(() => act('sheet.mark', { uuid: uuid(), group: g.uuid, day: d, slot: '', marks: { [e]: [x === 'P' ? 'A' : x === 'A' ? 'L' : 'P'] } }, { quick: true })) }
  return <Page wide title={`${groupName(g)}: ${t('হাজিরা খাতা')}`} sub={month(m)} actions={<><Btn icon="left" aria-label={t('আগের মাস')} onClick={() => setMonth(addMonth(m, -1))} /><Btn icon="right" aria-label={t('পরের মাস')} disabled={m >= thisMonth()} onClick={() => setMonth(addMonth(m, 1))} /><Btn icon="print" onClick={() => run(async () => print(await registerPage(me, g, m, people, mark, (d) => off(d, g)), me.letters))}>{t('প্রিন্ট')}</Btn><Btn kind="main" icon="register" onClick={back}>{t('আজকের হাজিরা')}</Btn></>}>
    {m < plus(today(), -70).slice(0, 7) && <p className="mute">{t('দুই মাসের আগের খাতা রিপোর্ট থেকে দেখুন।')}</p>}
    <div className="regwrap" tabIndex={0}><table className="reg"><thead><tr><th className="who"><span><i>{t('রোল')}</i><b>{t('নাম')}</b></span></th>{days.map((d) => <th key={d} className={d === today() ? 'now' : ''}>{n(+d.slice(8))}<br />{Array.from(dayName(weekday(d)))[0]}</th>)}<th className="sum">{t('উপ.')}</th><th className="sum">%</th></tr></thead>
      <tbody>{people.map(({ e, s }) => { let p = 0, a = 0; return <tr key={e.uuid}><td className="who"><span><i>{n(e.roll)}</i><b>{s.name}</b></span></td>{days.map((d) => { const x = mark(e.uuid, d), no = off(d, g); if (x === 'A') a++; else if (x && x !== 'E') p++; return <td key={d} className={`${x ?? ''}${no && !x ? ' off' : ''}${d === today() ? ' now' : ''}`} title={no ?? undefined}><button aria-label={`${s.name}, ${day(d)}: ${x ? t(MARKS[x][0]) : no ?? t('লেখা নেই')}`} onClick={() => void tap(e.uuid, d)}>{x === 'P' || x === 'G' ? <Icon name="check" size={18} /> : x === 'A' ? <Icon name="cross" size={16} /> : x === 'L' ? t('দে') : x === 'E' ? t('ছু') : ''}</button></td> })}<td className="sum">{n(p)}</td><td className={`sum${least && p + a && p / (p + a) * 100 < least ? ' bad' : ''}`}>{p + a ? n(Math.round(p / (p + a) * 100)) : ''}</td></tr> })}</tbody></table></div>
    <div className="key"><span><Icon name="check" size={16} /> {t('উপস্থিত')}</span><span><Icon name="cross" size={16} /> {t('অনুপস্থিত')}</span><span>{t('দে')}: {t('দেরি')}</span><span>{t('ছু')}: {t('ছুটি')}</span></div>
  </Page>
}

/** The phone at the gate reads the cards; no machine is needed. */
export function Scan() {
  const [way, setWay] = useState<'in' | 'out'>('in'), [group, setGroup] = useState(''), [last, setLast] = useState<{ name: string; at: string; bad?: boolean; note?: string }[]>([]), { run } = useDo()
  async function got(code: string) {
    if (!code.startsWith('GXA:')) { setLast((l) => [{ name: t('এটি প্রতিষ্ঠানের কার্ড নয়'), at: clock(), bad: true }, ...l].slice(0, 12)); return }
    const s = one('students', code.slice(4)), r = await run(() => act('sheet.scan', { uuid: uuid(), code, group: group || null, way }))
    setLast((l) => [r ? { name: r.name ?? s?.name ?? t('সেভ হয়েছে'), at: clock(), note: r.late ? t('দেরি') : way === 'out' ? t('বের হলো') : undefined } : { name: s?.name ?? t('চেনা যায়নি'), at: clock(), bad: true }, ...l].slice(0, 12))
  }
  return <Page title={t('কার্ড স্ক্যান করে হাজিরা')} up="/attendance"><div className="row"><Seg now={way} set={setWay} all={[['in', t('ঢুকছে')], ['out', t('বের হচ্ছে')]]} /><GroupPick value={group} set={setGroup} none={t('সব {group}')} /></div><Scanner found={(c) => void got(c)} />{last.length > 0 && <Part><ul className="lines" aria-live="polite">{last.map((x, i) => <li key={x.at + i}><div className="line"><span><b>{x.name}</b><small>{hour(x.at)}{x.note && ` · ${x.note}`}</small></span><Mark is={x.bad ? 'bad' : 'good'}>{x.bad ? t('হয়নি') : t('হয়েছে')}</Mark></div></li>)}</ul></Part>}</Page>
}

function Leaves() {
  const { run } = useDo(), [add, setAdd] = useState(false), list = [...records('leave')].sort((a, b) => (a.state === 'waiting' ? 0 : 1) - (b.state === 'waiting' ? 0 : 1) || b.data.from.localeCompare(a.data.from))
  return <><div className="row"><Btn icon="plus" onClick={() => setAdd(true)}>{t('ছুটির আবেদন লিখুন')}</Btn></div>{list.length ? <Part><ul className="lines">{list.slice(0, 80).map((r) => <li key={r.uuid}><div className="line"><span><b>{one('students', r.data.student)?.name}</b><small>{day(r.data.from, false)}{r.data.to !== r.data.from && ` - ${day(r.data.to, false)}`} · {r.data.why}</small></span>{r.state === 'waiting' ? <><Btn small icon="check" onClick={() => run(() => act('record.save', { uuid: r.uuid, kind: 'leave', data: r.data, state: 'yes' }), t('মঞ্জুর হয়েছে'))}>{t('মঞ্জুর')}</Btn><Btn small kind="quiet" onClick={() => run(() => act('record.save', { uuid: r.uuid, kind: 'leave', data: r.data, state: 'no' }), t('নামঞ্জুর হয়েছে'))}>{t('না')}</Btn></> : <Mark is={r.state === 'yes' ? 'good' : 'bad'}>{r.state === 'yes' ? t('মঞ্জুর') : t('নামঞ্জুর')}</Mark>}</div></li>)}</ul></Part> : <Empty icon="leave" title={t('কোনো ছুটির আবেদন নেই')} />}{add && <RecordLazy kind="leave" close={() => setAdd(false)} />}</>
}


export function StaffDays() {
  const [d, setDay] = useState(today()), { run } = useDo(), rows = by('staff_days', 'member'), [who, setWho] = useState<Row | null>(null), [x, setX] = useState<Row>({})
  const now = (u: string) => rows.get(u)?.find((r) => r.day.slice(0, 10) === d)
  const save = (member: string, more: Row) => run(() => act('staff.day', { member, day: d, state: 'P', ...more }), t('সেভ হয়েছে'))
  return <><div className="row"><Day value={d} max={today()} set={(v) => v && setDay(v)} style={{ width: 'auto' }} aria-label={t('তারিখ')} /></div><Part><ul className="lines">{staff().map((s) => { const r = now(s.uuid); return <li key={s.uuid}><div className="line"><span><b>{s.name}</b><small>{[r?.came && `${t('এসেছেন')} ${hour(r.came)}`, r?.went && `${t('গেছেন')} ${hour(r.went)}`, r?.note].filter(Boolean).join(' · ')}</small></span><span className="tri" role="radiogroup" aria-label={s.name}>{(['P', 'L', 'A', 'E'] as const).map((k) => <button key={k} role="radio" aria-checked={r?.state === k} className={{ P: 'good', L: 'mid', A: 'weak', E: 'mid' }[k]} onClick={() => k === 'L' ? (setWho(s), setX({ state: 'L', came: clock() })) : void save(s.uuid, { state: k, came: k === 'P' && d === today() ? r?.came ?? clock() : r?.came ?? null })}>{t(MARKS[k][0])}</button>)}</span><Btn small kind="quiet" icon="edit" aria-label={t('সময় ও নোট')} onClick={() => { setWho(s); setX({ state: r?.state ?? 'P', came: r?.came, went: r?.went, note: r?.note }) }} /></div></li> })}</ul></Part>
    {who && <Sheet title={who.name} close={() => setWho(null)} foot={<Btn kind="main" onClick={async () => { if (await save(who.uuid, x)) setWho(null) }}>{t('সেভ করুন')}</Btn>}><Field label={t('কখন এসেছেন')}><Time value={x.came} set={(came) => setX({ ...x, came: came || null })} /></Field><Field label={t('কখন গেছেন')}><Time value={x.went} set={(went) => setX({ ...x, went: went || null })} /></Field><Field label={t('নোট')}><Text value={x.note} set={(note) => setX({ ...x, note })} /></Field></Sheet>}</>
}
/** Fingerprint or card machines: they send a number and a time, never a fingerprint. Or the file from their stick. */
function Machine() {
  const { set, can, me } = useMe(), { run, busy } = useDo(), [r, setR] = useState<Row | null>(null)
  return <div className="stack"><Part title={t('মেশিন ছাড়াও সব চলে')}><p>{t('ফোনে QR কার্ড স্ক্যান করলেই হাজিরা হয়। ZKTeco মেশিন থাকলে সেটিও যুক্ত করা যায়। মেশিন শুধু আইডি ও সময় পাঠায়, আঙুলের ছাপ এখানে আসে না।')}</p></Part>
    <Part title={t('মেশিন যুক্ত করুন (ADMS)')} does={can('settings') && <LinkBtn small at="/settings/machine" icon="cog">{t('মেশিনের তালিকা')}</LinkBtn>}><ol className="stack tight"><li>{t('১. মেশিনের পেছনের সিরিয়াল নম্বরটি সেটিংসে লিখুন।')}</li><li>{t('২. মেশিনের Cloud Server / ADMS মেনুতে ঠিকানা দিন')}: <b>{new URL(me.institute.site_url).host.includes('geckox') ? 'geckox.net' : location.host}</b>, {t('পোর্ট')} 443, HTTPS on</li><li>{t('৩. মেশিনে শিক্ষার্থীর আইডি হিসেবে তার কোড আর স্টাফের জন্য স্টাফ নম্বর দিন।')}</li></ol><p className="mute">{t('যুক্ত মেশিন')}: {(set.devices ?? []).map((x: Row) => x.name || x.sn).join(', ') || t('নেই')}</p></Part>
    <Part title={t('মেশিনের ফাইল আপলোড')}><p>{t('পেনড্রাইভে নামানো attlog.dat বা .txt ফাইল দিন।')}</p><input type="file" accept=".dat,.txt,.csv" disabled={busy} onChange={(e) => { const f = e.target.files?.[0]; if (f) void run(async () => { const { post } = await import('../lib/api'), d = new FormData(); d.append('file', f); const x = await post('punches', d); setR(x); return x }) }} />{r && <div className="warnbox"><Icon name="info" /><span>{t('{0}টি লাইন পড়া হয়েছে।', n(r.read))} {r.unknown.length > 0 && t('এই আইডিগুলো চেনা যায়নি: {0}', r.unknown.join(', '))}</span></div>}</Part></div>
}
