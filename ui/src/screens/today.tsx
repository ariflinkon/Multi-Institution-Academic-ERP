import { get } from '../lib/api'
import { dueOf, enrolled, find, groupName, groups, inGroup, mine, phoneOf, slotsOn, staffName, useMe } from '../lib/me'
import { whatsapp } from '../lib/native'
import { go, to } from '../lib/route'
import { act, all, one, records, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { bangla, clock, day, dayName, hijri, hour, n, t, taka, today, weekday, language } from '../lib/words'
import { StaffPick } from '../parts/form'
import { Icon } from '../parts/icons'
import { Btn, LinkBtn, Mark, Page, Part, Sheet, useAsk, useDo } from '../parts/ui'
import { useState } from 'react'

export const Dates = () => { const { is, set } = useMe(), d = today(); return <div className="date"><b>{dayName(weekday(d))}{language() === 'bn' && t('বার')}, {day(d)}</b><span>{bangla(d)}{is('madrasa') && ` · ${hijri(d, set.hijri_shift)}`}</span></div> }
const Say = ({ to: at, icon, children }: { to?: string; icon?: string; children: React.ReactNode }) => <li>{icon && <Icon name={icon} size={20} />}{at ? <a {...to(at)}>{children}</a> : <span>{children}</span>}{at && <Icon name="right" size={18} />}</li>

/** Everybody starts with what has to be done today. The page differs with the work of the person. */
export function Today() {
  const m = useMe(), { role } = m.me.member
  if (!all('groups').length && m.can('settings')) return <First />
  if (role === 'teacher') return <Teacher />
  if (['accountant', 'collector'].includes(role)) return <Money />
  if (role === 'gate' || role === 'driver' || role === 'librarian' || role === 'warden') return <Small />
  return m.is('coaching') && m.has('batches') ? <Director /> : <Head />
}
function First() { return <Page title={t('শুরু করুন')}><Part title={t('প্রথমে এই তিনটি কাজ')}><ul className="lines"><li><a {...to('/groups')}><Icon name="grid" /><span><b>{t('{group} খুলুন')}</b><small>{t('সময়, কক্ষ, শিক্ষক ও ফি লিখুন')}</small></span></a></li><li><a {...to('/import')}><Icon name="upload" /><span><b>{t('Excel থেকে {student} আনুন')}</b><small>{t('নাম, অভিভাবক ও আগের বাকি একসাথে')}</small></span></a></li><li><a {...to('/staff')}><Icon name="person" /><span><b>{t('{teacher} ও স্টাফ যোগ করুন')}</b><small>{t('প্রত্যেকের নিজের পিন')}</small></span></a></li></ul></Part></Page> }

const Approve = () => { const x = all('approvals').filter((a) => a.state === 'waiting').length; return x ? <Say to="/approvals" icon="check">{t('অনুমোদনের অপেক্ষায়')} <b>{n(x)}</b> {t('টি কাজ')}</Say> : null }
const takenToday = () => all('receipts').filter((r) => r.day.slice(0, 10) === today()).reduce((x, r) => x + r.total, 0)

/** The page of the morning: who did not come, which class has no teacher, how much is still to be collected. */
function Head() {
  const m = useMe(), { can, has, me } = m, a = useAsk(() => get('morning'), []), d: Row | undefined = a.data, day0 = today()
  // Without internet the same page is made from what lies on the phone.
  const strips: Row[] = d?.groups ?? groups(['class', 'jamat', 'hifz']).map((g) => { const on = inGroup(g.uuid, ['active']), s = all('sheets').find((x) => x.group === g.uuid && x.day.slice(0, 10) === day0 && !x.slot), x = on.map((o) => s?.marks[o.e.uuid]?.[0]); return { group: g.uuid, name: groupName(g), all: on.length, marked: !!s, there: x.filter((k) => k && 'PLG'.includes(k)).length, away: x.filter((k) => k === 'A').length, late: x.filter((k) => k === 'L').length, leave: x.filter((k) => k === 'E').length } })
  const used = strips.filter((s) => s.all), marked = used.filter((s) => s.marked), sum = (k: string) => marked.reduce((x, s) => x + s[k], 0), away: Row[] = d?.away ?? []
  const [cover, setCover] = useState<Row | null>(null), holiday = records('holiday').find((h) => h.data.from <= day0 && h.data.to >= day0)
  return <Page title={t('আজকের পাতা')} sub={me.member.name} actions={can('students') && <LinkBtn at="/join" icon="plus" kind="main">{t('ভর্তি')}</LinkBtn>}>
    <div className="khata"><Dates /><ul className="say">
      {holiday && <Say to="/records/holiday" icon="today">{t('আজ ছুটি')}: <b>{holiday.data.name}</b></Say>}
      {has('attendance') && <Say to="/attendance" icon="register">{marked.length ? <>{t('এসেছে')} <b>{n(sum('there'))}</b> {t('জন, আসেনি')} <b className={sum('away') ? 'bad' : ''}>{n(sum('away'))}</b> {t('জন')}{used.length > marked.length && <small> · {t('{0}টি {group} হাজিরা বাকি', n(used.length - marked.length))}</small>}</> : t('আজকের হাজিরা এখনো নেওয়া হয়নি')}</Say>}
      {can('fees', 'reports') && <Say to={can('fees') ? '/fees' : '/reports'} icon="taka">{t('আজ আদায়')} <b>{taka(d?.taken ?? takenToday())}</b>, {t('মোট বাকি')} <b className="bad">{taka(d?.due ?? all('charges').reduce((x, c) => x + Math.max(0, c.due), 0))}</b></Say>}
      {has('staff') && d && <Say to="/staff" icon="person">{d.staff_away.length ? <>{t('আসেননি')}: <b>{d.staff_away.map((s: Row) => s.name).join(', ')}</b></> : t('সব {teacher} ও স্টাফ আছেন')}</Say>}
      {can('approve') && <Approve />}
    </ul></div>
    {d && d.staff_away.some((s: Row) => s.slots?.length) && <Part title={t('যে ক্লাসে আজ {teacher} নেই')}><ul className="lines">{d.staff_away.flatMap((s: Row) => (s.slots ?? []).map((x: Row) => <li key={x.slot}><div className="line"><span><b>{x.group}, {x.subject}</b><small>{hour(x.from)} · {s.name}</small></span>{x.cover ? <Mark is="good">{x.cover}</Mark> : <Btn small icon="swap" onClick={() => setCover(x)}>{t('বদলি দিন')}</Btn>}</div></li>))}</ul></Part>}
    {used.length > 0 && has('attendance') && <Part title={t('{group} ধরে আজ')} does={<div className="key"><span><i className="g" />{t('এসেছে')}</span><span><i className="m" />{t('দেরি')}</span><span><i className="w" />{t('আসেনি')}</span></div>}><div className="rooms">{used.map((s) => <a key={s.group} {...to(`/attendance/${s.group}`)}><b>{s.name}</b>{s.marked ? <span>{n(s.there)}/{n(s.all)}</span> : <Mark is="none">{t('হাজিরা বাকি')}</Mark>}<span className="parts">{s.marked && <><i style={{ width: `${(s.there - s.late) / s.all * 100}%` }} /><i className="l" style={{ width: `${s.late / s.all * 100}%` }} /><i className="a" style={{ width: `${s.away / s.all * 100}%` }} /><i className="e" style={{ width: `${s.leave / s.all * 100}%` }} /></>}</span></a>)}</div></Part>}
    {away.length > 0 && <Part title={t('আজ আসেনি')} does={<LinkBtn at="/messages" small icon="send">{t('জানান')}</LinkBtn>}><ul className="lines">{away.slice(0, 30).map((s) => <li key={s.student + s.group}><div className="line"><span><a {...to(`/student/${s.student}`)}><b>{s.name}</b></a><small>{s.group}{s.why && ` · ${s.why}`}</small></span>{s.phone && <a className="btn small only" href={`tel:${s.phone}`} aria-label={t('ফোন করুন')}><Icon name="phone" size={18} /></a>}</div></li>)}</ul></Part>}
    {d && (d.permits.length > 0 || d.low.length > 0) && <Part title={t('নজরে রাখুন')}><ul className="lines">{d.permits.map((p: Row) => <li key={p.name}><a {...to('/records/permit')}><Icon name="paper" /><span><b>{p.name}</b><small>{t('মেয়াদ শেষ')}: {day(p.ends)}</small></span></a></li>)}{d.low.map((p: string) => <li key={p}><a {...to('/store')}><Icon name="box" /><span><b>{p}</b><small>{t('স্টক কমে গেছে')}</small></span></a></li>)}</ul></Part>}
    {cover && <Cover slot={cover} close={() => { setCover(null); a.again() }} />}
  </Page>
}
function Cover({ slot, close }: { slot: Row; close: () => void }) {
  const [who, setWho] = useState(''), { run, busy } = useDo()
  return <Sheet title={t('বদলি ক্লাস')} close={close} foot={<Btn kind="main" busy={busy} disabled={!who} onClick={async () => { if (await run((x) => act('record.save', { uuid: uuid(), kind: 'cover', data: { day: today(), slot: slot.slot, member: who }, ...x }), t('বদলি ঠিক হয়েছে'))) close() }}>{t('ঠিক করুন')}</Btn>}><p><b>{slot.group}, {slot.subject}</b><br />{hour(slot.from)} - {hour(slot.to)}</p><p>{t('এই সময়ে যাঁরা ফাঁকা')}</p>{slot.free?.length ? <div className="stack tight">{slot.free.map((f: Row) => <Btn key={f.uuid} kind={who === f.uuid ? 'main' : 'plain'} onClick={() => setWho(f.uuid)}>{f.name}</Btn>)}</div> : <><p className="mute">{t('কেউ ফাঁকা নেই। তবু কাউকে দিতে পারেন।')}</p><StaffPick value={who} set={setWho} roles={['teacher', 'head']} /></>}</Sheet>
}

/** A coaching centre: batches of today, money, free seats and whom to phone. */
function Director() {
  const m = useMe(), { can, has } = m, d = today(), slots = slotsOn(weekday(d)), leads = records('lead').filter((r) => !['in', 'lost'].includes(r.state) && r.data.next && r.data.next <= d), promises = records('promise').filter((r) => r.data.on <= d && dueOf(r.data.student, d) > 0)
  const seats = groups(['batch']).filter((g) => g.seats).map((g) => ({ g, n: inGroup(g.uuid).length })), free = seats.reduce((x, s) => x + Math.max(0, s.g.seats - s.n), 0), sheets = all('sheets').filter((s) => s.day.slice(0, 10) === d), shut = records('closure').find((c) => c.data.from <= d && c.data.to >= d), now = clock()
  return <Page title={t('আজকের পাতা')} sub={m.me.member.name} actions={can('students') && <LinkBtn at="/join" icon="plus" kind="main">{t('ভর্তি')}</LinkBtn>}>
    {shut && <div className="warnbox"><Icon name="warn" /><span>{t('সরকারি নির্দেশে {0} পর্যন্ত বন্ধ', day(shut.data.to))}</span></div>}
    <div className="khata"><Dates /><ul className="say">
      <Say to="/board" icon="board">{t('আজ')} <b>{n(slots.length)}</b> {t('টি ক্লাস')}{sheets.length > 0 && <>, {t('হাজিরা হয়েছে {0}টির', n(new Set(sheets.map((s) => s.group)).size))}</>}</Say>
      {can('fees') && <Say to="/fees" icon="taka">{t('আজ আদায়')} <b>{taka(takenToday())}</b>, {t('মোট বাকি')} <b className="bad">{taka(all('charges').reduce((x, c) => x + Math.max(0, c.due), 0))}</b></Say>}
      <Say to="/report/seats" icon="people">{t('ফাঁকা আসন')} <b>{n(free)}</b></Say>{can('approve') && <Approve />}</ul></div>
    {(has('leads') && can('leads') || promises.length > 0) && <Part title={t('আজ যাদের ফোন করতে হবে')} does={<Mark is={leads.length + promises.length ? 'mid' : 'good'}>{n(leads.length + promises.length)}</Mark>}>{leads.length + promises.length ? <ul className="lines">{leads.slice(0, 15).map((r) => <li key={r.uuid}><div className="line"><span><a {...to(`/leads/${r.uuid}`)}><b>{r.data.name}</b></a><small>{t('ভর্তির খোঁজ')} · {one('records', r.data.course)?.data.name ?? r.data.level ?? r.data.source}{r.data.next < d && ` · ${t('{0} থেকে বাকি', day(r.data.next, false))}`}</small></span><Call phone={r.data.phone} /></div></li>)}{can('fees') && promises.slice(0, 15).map((r) => <li key={r.uuid}><div className="line"><span><a {...to(`/student/${r.data.student}`)}><b>{one('students', r.data.student)?.name}</b></a><small>{t('আজ টাকা দেওয়ার কথা')} · {taka(dueOf(r.data.student, d))}</small></span><Call phone={phoneOf(one('students', r.data.student))} /></div></li>)}</ul> : <p className="mute">{t('আজ কাউকে ফোন করা বাকি নেই।')}</p>}</Part>}
    <Part title={t('আজকের ব্যাচ')}>{slots.length ? <ul className="lines">{slots.map((s) => { const g = one('groups', s.group)!, on = inGroup(s.group).length; return <li key={s.id}><a {...to(`/attendance/${s.group}`)}><span><b>{hour(s.from)}</b> {groupName(g)}<small>{staffName(s.member)}{s.room && ` · ${one('records', s.room)?.data.name ?? ''}`} · {t('{0}/{1} আসন', n(on), n(g.seats ?? '∞'))}</small></span>{sheets.some((x) => x.group === s.group) ? <Mark is="good">{t('হাজিরা হয়েছে')}</Mark> : s.from <= now && s.to >= now ? <Mark is="mid">{t('চলছে')}</Mark> : null}</a></li> })}</ul> : <p className="mute">{t('আজ কোনো ব্যাচ নেই।')}</p>}</Part>
    {seats.some((s) => s.n < s.g.seats / 2) && <Part title={t('কম ভরা ব্যাচ')}><div className="rooms">{seats.filter((s) => s.n < s.g.seats / 2).slice(0, 8).map((s) => <a key={s.g.uuid} {...to(`/group/${s.g.uuid}`)}><b>{groupName(s.g)}</b><span>{n(s.n)}/{n(s.g.seats)}</span></a>)}</div></Part>}
  </Page>
}
export const Call = ({ phone, text }: { phone?: string | null; text?: string }) => phone ? <><a className="btn small only" href={`tel:${phone}`} aria-label={t('ফোন করুন')}><Icon name="phone" size={18} /></a><Btn small icon="message" aria-label="WhatsApp" onClick={() => void whatsapp(phone, text ?? '')} /></> : null

/** A teacher: the class of this hour first, with one tap to its register. */
function Teacher() {
  const m = useMe(), { has, is } = m, me = m.me.member.uuid, d = today(), now = clock(), cover = records('cover').filter((c) => c.data.day === d && c.data.member === me).map((c) => one('records', c.data.slot)?.data).filter(Boolean) as Row[]
  const slots = [...slotsOn(weekday(d), me), ...cover.map((c) => ({ ...c, id: 'c' + c.from, cover: true }) as Row)].sort((a, b) => a.from.localeCompare(b.from)), on = slots.find((s) => s.from <= now && s.to >= now) ?? slots.find((s) => s.from > now), own = mine(me)
  const papers = all('papers').filter((p) => { const e = one('exams', p.exam); if (!e || e.state === 'published' || p.data?.gone) return false; const s = one('subjects', p.subject); return (s?.teacher ?? p.member) === me && inGroup(p.group, ['active']).some((x) => !p.marks?.[x.e.uuid]) && (!p.day || p.day.slice(0, 10) <= d) })
  const handed = records('handin').filter((r) => r.state === 'new').length, sheets = all('sheets').filter((s) => s.day.slice(0, 10) === d && !s.slot)
  const extra = (g: string) => one('groups', g)?.kind === 'hifz'
  return <Page title={t('আজকের পাতা')} sub={m.me.member.name}>
    {on && <div className="next"><div><small>{on.from <= now ? t('এখন চলছে') : t('এরপর')} · {hour(on.from)} - {hour(on.to)}{on.cover ? ` · ${t('বদলি')}` : ''}</small><h2>{groupName(one('groups', on.group))}{on.subject && `, ${on.subject}`}</h2><small>{t('{0} জন {student}', n(inGroup(on.group).length))}{on.room && ` · ${one('records', on.room)?.data.name ?? ''}`}</small></div><div className="row">{has('attendance') && <LinkBtn at={`/attendance/${on.group}`} icon="register">{t('হাজিরা নিন')}</LinkBtn>}{extra(on.group) ? <LinkBtn at={`/hifz/${on.group}`} icon="quran">{t('সবক লিখুন')}</LinkBtn> : <LinkBtn at={`/lessons/${on.group}`} icon="book">{t('আজকের পড়া')}</LinkBtn>}</div></div>}
    <div className="khata"><Dates /><ul className="say">
      {papers.map((p) => <Say key={p.uuid} to={`/marks/${p.uuid}`} icon="exam">{t('নম্বর দেওয়া বাকি')}: <b>{p.name}</b> <small>{groupName(one('groups', p.group))}</small></Say>)}
      {handed > 0 && <Say to="/lessons?hand=1" icon="paper">{t('দেখা বাকি বাড়ির কাজ')} <b>{n(handed)}</b></Say>}
      {!papers.length && !handed && !slots.length && <Say icon="check">{t('আজ রুটিনে কোনো ক্লাস নেই। নিচ থেকে {group} বেছে কাজ করতে পারেন।')}</Say>}
      {slots.map((s) => <Say key={s.id} to={`/attendance/${s.group}`} icon="clock">{hour(s.from)} · <b>{groupName(one('groups', s.group))}</b> {s.subject}</Say>)}</ul></div>
    <Part title={t('আমার {group}')}><ul className="lines">{own.map((g) => <li key={g.uuid}><div className="line"><span><b>{groupName(g)}</b><small>{t('{0} জন {student}', n(inGroup(g.uuid).length))}</small></span>{has('attendance') && (sheets.some((s) => s.group === g.uuid) ? <Mark is="good">{t('হাজিরা হয়েছে')}</Mark> : <LinkBtn at={`/attendance/${g.uuid}`} small icon="register">{t('হাজিরা')}</LinkBtn>)}{g.kind === 'hifz' ? <LinkBtn at={`/hifz/${g.uuid}`} small icon="quran">{t('সবক')}</LinkBtn> : has('study') && <LinkBtn at={`/lessons/${g.uuid}`} small icon="book">{t('পড়া')}</LinkBtn>}</div></li>)}{!own.length && <li><p className="mute">{t('আপনাকে এখনো কোনো {group} দেওয়া হয়নি। {head}-কে বলুন।')}</p></li>}</ul></Part>
    {has('kg') && is('kg') && <Warned groups={own.map((g) => g.uuid)} />}
  </Page>
}
/** Allergies, illnesses and medicine of the children of this teacher, always in sight. */
export function Warned({ groups: ids }: { groups: string[] }) {
  const kids = ids.flatMap((g) => inGroup(g)).filter((x) => x.s.data?.allergy || x.s.data?.illness), med = records('medicine').filter((r) => r.state === 'yes' && r.data.until >= today() && ids.some((g) => inGroup(g).some((x) => x.s.uuid === r.data.student)))
  return kids.length + med.length ? <div className="warnbox bad"><Icon name="warn" /><div><b>{t('খেয়াল রাখুন')}</b><ul>{kids.map((x) => <li key={x.e.uuid}>{x.s.name}: {[x.s.data.allergy && `${t('অ্যালার্জি')} ${x.s.data.allergy}`, x.s.data.illness].filter(Boolean).join(', ')}</li>)}{med.map((r) => <li key={r.uuid}><a {...to('/care?tab=medicine')}>{one('students', r.data.student)?.name}: {r.data.name}, {r.data.times}</a></li>)}</ul></div></div> : null
}
/** Whoever takes money: find somebody, take it, give the receipt. */
function Money() {
  const { can, has, me } = useMe(), [q, setQ] = useState(''), list = q ? find(q).slice(0, 8) : [], mine0 = all('receipts').filter((r) => r.day.slice(0, 10) === today() && r.member === me.member.uuid), claims = records('claim').filter((r) => r.state === 'waiting').length, clash = all('conflicts').filter((c) => !c.fixed_at).length
  return <Page title={t('আজকের পাতা')} sub={me.member.name}>
    {can('fees') && has('fees') && <div className="stack tight"><div className="row"><label className="search"><Icon name="search" size={20} /><input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('কার টাকা নেবেন? নাম, রোল বা মোবাইল')} /></label><LinkBtn at="/fees?scan=1" icon="scan">{t('QR')}</LinkBtn></div>{list.length > 0 && <Part><ul className="lines">{list.map((s) => <li key={s.uuid}><button onClick={() => go(`/collect/${s.uuid}`)}><span><b>{s.name}</b><small>{enrolled(s.uuid).map((x) => `${groupName(x.g)}${x.e.roll ? ` ${n(x.e.roll)}` : ''}`).join(', ')}</small></span><b className={dueOf(s.uuid) ? 'bad' : 'good'}>{dueOf(s.uuid) ? taka(dueOf(s.uuid)) : t('বাকি নেই')}</b></button></li>)}</ul></Part>}</div>}
    <div className="khata"><Dates /><ul className="say"><Say to="/receipts" icon="receipt">{t('আমি আজ নিয়েছি')} <b>{taka(mine0.reduce((x, r) => x + r.total, 0))}</b> <small>{t('{0}টি রসিদ', n(mine0.length))}</small></Say>{can('fees') && <Say to="/fees" icon="taka">{t('মোট বাকি')} <b className="bad">{taka(all('charges').reduce((x, c) => x + Math.max(0, c.due), 0))}</b></Say>}{claims > 0 && <Say to="/approvals" icon="check">{t('অভিভাবকের জমা যাচাই বাকি')} <b>{n(claims)}</b></Say>}{clash > 0 && <Say to="/approvals" icon="warn">{t('সংঘর্ষ')} <b className="bad">{n(clash)}</b></Say>}{has('funds') && can('donate') && <Say to="/funds" icon="hand">{t('দান নিন')}</Say>}</ul></div>
  </Page>
}
function Small() {
  const { me, has } = useMe(), r = me.member.role, out = records('outing').filter((x) => x.state === 'out')
  return <Page title={t('আজকের পাতা')} sub={me.member.name}><div className="khata"><Dates /><ul className="say">
    {r === 'gate' && has('kg') && <Say to="/pickup" icon="hand">{t('শিশু হস্তান্তর')} <small>{t('আজ {0} জন গেছে', n(records('handover').filter((x) => x.day?.slice(0, 10) === today()).length))}</small></Say>}{r === 'gate' && has('gate') && <Say to="/gate" icon="gate">{t('দর্শনার্থী')} <small>{t('ভেতরে আছেন {0} জন', n(records('visitor').filter((x) => !x.data.left && x.data.came?.slice(0, 10) === today()).length))}</small></Say>}
    {r === 'warden' && <Say to="/hostel" icon="meal">{t('মিল ও আবাসিক')}</Say>}{has('hostel') && ['warden', 'gate'].includes(r) && <Say to="/hostel?tab=outing" icon="out">{t('বাইরে আছে')} <b>{n(out.length)}</b> {t('জন')}{out.some((x) => new Date(x.data.due) < new Date()) && <Mark is="bad">{t('দেরি হয়েছে')}</Mark>}</Say>}{r === 'warden' && has('waqt') && <Say to="/attendance" icon="register">{t('ওয়াক্তের হাজিরা')}</Say>}
    {r === 'driver' && <Say to="/transport" icon="bus">{t('আজকের রুট ও ওঠা-নামা')}</Say>}{r === 'librarian' && <Say to="/library" icon="library">{t('ফেরত আসেনি')} <b>{n(records('loan').filter((x) => !x.data.back && x.data.due < today()).length)}</b> {t('টি বই')}</Say>}<Say to="/notices" icon="notice">{t('নোটিশ')}</Say></ul></div></Page>
}
