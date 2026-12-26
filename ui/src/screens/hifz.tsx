import { useMemo, useState } from 'react'
import { get } from '../lib/api'
import { mapOf, nextLesson, said, SURAS, type HifzMap, type Para } from '../lib/hifz'
import { groupName, groups, inGroup, mine, useMe } from '../lib/me'
import { whatsapp } from '../lib/native'
import { go, to } from '../lib/route'
import { act, one, records, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { day, month, n, t, today } from '../lib/words'
import { Area, Day, Face, Field, Num, Select, Text } from '../parts/form'
import { Icon } from '../parts/icons'
import { Bar, Btn, Empty, LinkBtn, Mark, Page, Part, Sheet, Tabs, useDo, useOver } from '../parts/ui'
import { Register } from './records'

const GOOD: Record<string, string> = { good: 'ভালো', mid: 'মধ্যম', weak: 'দুর্বল' }
/** Thirty paras in one look: how much is known, what is weak, what was not heard for long. Read from the right, like the book. */
export function Paras({ map, now, on }: { map: HifzMap; now?: number; on?: (p: number) => void }) {
  const [seen, setSeen] = useState<Para | null>(null)
  return <div className="stack tight"><div className="paras">{map.paras.map((p) => <button key={p.para} className={`${p.quality && p.have ? p.quality : ''}${p.have ? '' : ' none'}${(now ?? seen?.para) === p.para ? ' on' : ''}`} onClick={() => { setSeen(p); on?.(p.para) }} aria-label={t('পারা {0}, {1}/{2} পৃষ্ঠা{3}', n(p.para), n(p.have), n(p.pages), p.quality ? `, ${t(GOOD[p.quality])}` : '')}><span className="fill" style={{ height: `${p.pages ? p.have / p.pages * 100 : 0}%` }} /><b>{n(p.para)}</b>{p.old && <span className="flag"><Icon name="clock" size={14} /></span>}<small>{p.have ? `${n(p.have)}/${n(p.pages)}` : ''}</small></button>)}</div>
    <div className="key"><span><i className="g" />{t('ভালো')}</span><span><i className="m" />{t('মধ্যম')}</span><span><i className="w" />{t('দুর্বল')}</span><span><Icon name="clock" size={14} />{t('অনেক দিন শোনানো হয়নি')}</span></div>
    {seen && !on && <p><b>{t('পারা {0}', n(seen.para))}</b>: {t('{0}/{1} পৃষ্ঠা মুখস্থ', n(seen.have), n(seen.pages))}{seen.quality && `, ${t(GOOD[seen.quality])}`}. {seen.last ? t('শেষ শোনানো {0} ({1} দিন আগে)', day(seen.last), n(seen.days)) : t('এখানে এখনো শোনানো হয়নি')}</p>}
    <p>{t('মোট {0}/{1} পৃষ্ঠা', n(map.done), n(map.pages))}{map.end && <> · {t('এই গতিতে শেষ হতে পারে {0}', month(map.end))} <small>({t('শুধু অনুমান')})</small></>}</p></div>
}
type Line = { uuid: string; student: string; kind: string; para: number; from: number; to: number; sura?: number | null; ayah?: string | null; mistakes: number; stuck: number; tajweed: number; quality?: string; note?: string | null }

/** One teacher, twenty or thirty students: what was given yesterday is there already, one tap on the quality keeps the line. */
export function Hifz({ id }: { id?: string }) {
  const m = useMe(), { set, me } = m, own = mine(me.member.uuid).filter((g) => g.kind === 'hifz'), list = own.length && me.member.role === 'teacher' ? own : groups(['hifz']), g = list.find((x) => x.uuid === id) ?? list[0], [on, setOn] = useState(today()), [tab, setTab] = useState('write')
  const people = useMemo(() => g ? inGroup(g.uuid, ['active']) : [], [g]) // eslint-disable-line react-hooks/exhaustive-deps
  if (!g) return <Page title={t('হিফজ')}><Empty icon="quran" title={t('এখনো কোনো হিফজ দল নেই')}>{m.can('settings') && <LinkBtn at="/groups" kind="main" icon="plus">{t('দল তৈরি করুন')}</LinkBtn>}</Empty></Page>
  const done = people.filter((x) => said(x.s.uuid).some((r) => r.day.slice(0, 10) === on)).length
  return <Page wide title={t('হিফজ')} sub={`${groupName(g)} · ${t('{0}/{1} জন শুনিয়েছে', n(done), n(people.length))}`} actions={<LinkBtn at="/noorani" icon="star">{t('নাজেরা ও আমল')}</LinkBtn>}>
    <div className="row">{list.length > 1 && <Select aria-label={t('দল')} value={g.uuid} set={(x) => go(`/hifz/${x}`)} all={list.map((x) => [x.uuid, groupName(x)])} />}<Day aria-label={t('তারিখ')} max={today()} value={on} set={(x) => x && setOn(x)} /></div>
    <Tabs now={tab} set={setTab} all={[['write', t('আজকের শোনা')], ['map', t('৩০ পারার মানচিত্র')], ['old', t('শোনানো বাকি')], ...(me.registers.ceremony ? [['end', t('পরীক্ষা, খতম ও দস্তারবন্দি')] as [string, string]] : [])]} />
    {tab === 'write' && (people.length ? <div className="stack">{people.map((x) => <One key={x.s.uuid + on} x={x} on={on} set={set} />)}</div> : <Empty icon="people" title={t('এই দলে কোনো {student} নেই')} />)}
    {tab === 'map' && <div className="cols2">{people.map((x) => <Part key={x.s.uuid} title={<a {...to(`/student/${x.s.uuid}?tab=hifz`)}>{n(x.e.roll)}. {x.s.name}</a>} does={<Share s={x.s} />}><Paras map={mapOf(x.s.uuid, set)} /></Part>)}</div>}
    {tab === 'old' && <Old people={people} set={set} />}
    {tab === 'end' && <Register kind="ceremony" does={(r) => r.data.type !== 'সবিনা' && m.can('students') ? <LinkBtn at={`/documents?tab=make&type=hifz&students=${r.data.students.join(',')}`} icon="receipt">{t('সনদ তৈরি')}</LinkBtn> : null} />}
  </Page>
}
function Share({ s }: { s: Row }) { const { run, busy } = useDo(); return <Btn small icon="share" busy={busy} aria-label={t('সাপ্তাহিক রিপোর্ট শেয়ার')} onClick={() => run(async () => { const x: Row = await get(`words/hifz/${s.uuid}`); await whatsapp(x.phone, x.body); await act('message.shared', { by: 'whatsapp', event: 'hifz', student: s.uuid, body: x.body, to: x.phone }).catch(() => {}); return true })}>{t('সপ্তাহের রিপোর্ট')}</Btn> }
function Old({ people, set }: { people: { s: Row; e: Row }[]; set: Row }) {
  const rows = people.map((x) => ({ x, m: mapOf(x.s.uuid, set) })).map((r) => ({ ...r, old: r.m.paras.filter((p) => p.old) })).filter((r) => r.old.length || r.m.hear.length)
  return rows.length ? <Part title={t('আজ কোন পারা শুনবেন')}><ul className="lines">{rows.map(({ x, m, old }) => <li key={x.s.uuid}><div className="line"><span><b>{x.s.name}</b><small>{m.hear.length ? `${t('আজ শুনুন: পারা {0}', m.hear.map((p) => n(p)).join(', '))}` : t('আজ বাকি নেই')}</small>{old.length > 0 && <small className="bad">{old.slice(0, 8).map((p) => p.days === null ? t('পারা {0} কখনো নয়', n(p.para)) : t('পারা {0}, {1} দিন', n(p.para), n(p.days))).join(' · ')}</small>}</span>{old.length > 0 ? <Mark is="mid">{t('{0} পারা পুরনো', n(old.length))}</Mark> : <Mark is="good">{t('ঠিক আছে')}</Mark>}</div></li>)}</ul></Part> : <Empty icon="quran" title={t('পুরো মুখস্থ পারা হলে এখানে শোনানোর তালিকা আসবে')} />
}
function One({ x, on, set }: { x: { s: Row; e: Row }; on: string; set: Row }) {
  const s = x.s, pages: number[] = set.mushaf.pages, map = mapOf(s.uuid, set), W: Record<string, string> = set.hifz_words, { say } = useOver(), all = said(s.uuid), here = all.filter((r) => r.day.slice(0, 10) === on)
  // Before the first tap: the new lesson after yesterday's, the para of these days, and the old one whose turn it is.
  const [draft, setDraft] = useState<Record<string, Line>>(() => {
    const next = nextLesson(s.uuid, map, pages), base = { student: s.uuid, mistakes: 0, stuck: 0, tajweed: 0 }, seven = all.filter((r) => r.kind === 'sabaq' && r.day.slice(0, 10) < on).at(-1)?.para ?? next.para, old = map.hear.find((p) => p !== seven) ?? map.paras.find((p) => p.have >= p.pages && p.para !== seven)?.para ?? seven, out: Record<string, Line> = {}
    for (const [kind, p] of [['sabaq', next], ['seven', { para: seven, from: 1, to: pages[seven - 1] }], ['old', { para: old, from: 1, to: pages[old - 1] }]] as const) { const r = here.filter((q) => q.kind === kind)[0]; out[kind] = r ? { uuid: r.uuid, student: s.uuid, kind, para: r.para, from: +r.data.from, to: +r.data.to, sura: r.data.sura, ayah: r.data.ayah, note: r.data.note, mistakes: r.mistakes, stuck: r.stuck, tajweed: r.tajweed, quality: r.quality } : { ...base, uuid: uuid(), kind, ...p } }
    return out
  })
  const [more, setMore] = useState<string | null>(null)
  const put = (kind: string, d: Partial<Line>) => { const l = { ...draft[kind], ...d }; if (d.para && d.para !== draft[kind].para) { l.from = 1; l.to = kind === 'sabaq' ? 1 : pages[Math.min(30, Math.max(1, d.para)) - 1] } setDraft({ ...draft, [kind]: l }); if (l.quality) keep(l) }
  const keep = (l: Line, gone = false) => { if (!(l.para >= 1 && l.para <= 30)) return say(t('পারা ১ থেকে ৩০'), true); if (!(l.from >= 1 && l.from <= l.to && l.to <= pages[l.para - 1])) return say(t('এই পারায় {0} পৃষ্ঠা আছে', n(pages[l.para - 1])), true); void act('recite.save', { day: on, lines: [{ ...l, quality: l.quality ?? 'good', ...(gone ? { gone: true } : {}) }] }).catch((e) => say(e.message, true)) }
  const num = (kind: string, k: 'para' | 'from' | 'to' | 'mistakes' | 'stuck' | 'tajweed', label: string) => <Small label={label} value={draft[kind][k]} set={(v) => put(kind, { [k]: v })} />
  return <article className="recite"><header><Face s={s} size={36} /><b className="grow">{n(x.e.roll)}. {s.name}</b><small className="deskonly">{t('{0}/{1} পৃষ্ঠা', n(map.done), n(map.pages))}</small><span style={{ width: 80 }}><Bar part={map.done} of={map.pages} /></span></header><div className="say3">{['sabaq', 'seven', 'old'].map((k) => { const l = draft[k]; return <div key={k}><b>{t(W[k])}</b><div className="put">{num(k, 'para', t('পারা'))}{num(k, 'from', t('পৃষ্ঠা'))}{num(k, 'to', '-')}<span className="deskonly put">{num(k, 'mistakes', t('ভুল'))}{num(k, 'stuck', t('আটকেছে'))}{num(k, 'tajweed', t('তাজবিদ'))}</span><span className="tri" role="radiogroup" aria-label={t('মান')}>{Object.entries(GOOD).map(([q, name]) => <button key={q} type="button" role="radio" aria-checked={l.quality === q} className={q} onClick={() => put(k, { quality: q })}>{t(name)}</button>)}</span><Btn small kind="quiet" icon="more" aria-label={t('ভুলের গণনা, সূরা, আয়াত ও নোট')} onClick={() => setMore(k)} />{!!(l.mistakes || l.stuck || l.tajweed) && <small className="phoneonly">{t('ভুল')} {n(l.mistakes)}, {t('আটকেছে')} {n(l.stuck)}, {t('তাজবিদ')} {n(l.tajweed)}</small>}</div></div> })}</div>
    {more && <Sheet title={`${s.name}, ${t(W[more])}`} close={() => setMore(null)} foot={<><Btn kind="main" onClick={() => { if (!draft[more].quality) put(more, { quality: 'good' }); setMore(null) }}>{t('ঠিক আছে')}</Btn>{here.some((r) => r.uuid === draft[more].uuid) && <Btn icon="trash" onClick={() => { keep(draft[more], true); setDraft({ ...draft, [more]: { ...draft[more], uuid: uuid(), quality: undefined, mistakes: 0, stuck: 0, tajweed: 0 } }); setMore(null) }}>{t('এই লেখা বাদ দিন')}</Btn>}</>}>{(['mistakes', 'stuck', 'tajweed'] as const).map((k) => <div key={k} className="line"><span>{t({ mistakes: 'ভুল', stuck: 'আটকে যাওয়া', tajweed: 'তাজবিদের ভুল' }[k])}</span><span className="row"><Btn icon="minus" aria-label={t('কমান')} onClick={() => put(more, { [k]: Math.max(0, draft[more][k] - 1) })} /><b className="big">{n(draft[more][k])}</b><Btn icon="plus" kind="main" aria-label={t('বাড়ান')} onClick={() => put(more, { [k]: draft[more][k] + 1 })} /></span></div>)}<Field label={t('সূরা')}><Select value={draft[more].sura ? String(draft[more].sura) : ''} set={(v) => put(more, { sura: v ? +v : null })} none={t('না লিখুন')} all={SURAS.map((q, i) => [String(i + 1), `${n(i + 1)}. ${q}`])} /></Field><Field label={t('আয়াত')}><Text value={draft[more].ayah} set={(ayah) => put(more, { ayah })} placeholder={t('১-১৫')} /></Field><Field label={t('নোট')}><Area rows={2} value={draft[more].note} set={(note) => put(more, { note })} /></Field></Sheet>}</article>
}
function Small({ label, value, set }: { label: string; value: number; set: (x: number) => void }) { const [text, write] = useState<string | null>(null); return <label>{label}<Num aria-label={label} inputMode="numeric" value={text ?? n(value)} onFocus={(e) => e.target.select()} set={(v) => write(v)} onBlur={() => { if (text !== null && text !== '' && +text !== value) set(Math.round(+text)); write(null) }} /></label> }

/** Reading, first lessons and conduct, for those who do not memorise yet. */
export function Noorani() {
  const m = useMe(), { has, me } = m, all = ([['reading', 'নাজেরা ও নূরানী', has('noorani')], ['amal', 'আমল ও আখলাক', has('amal')]] as [string, string, boolean][]).filter((x) => x[2] && me.registers[x[0]]), [tab, setTab] = useState(all[0]?.[0] ?? ''), last = new Map<string, Row>()
  for (const r of records('reading').sort((a, b) => (a.day ?? '').localeCompare(b.day ?? ''))) last.set(`${r.data.student}:${r.data.topic}`, r)
  return <Page wide title={t('নাজেরা, নূরানী ও আমল')}><Tabs now={tab} set={setTab} all={all.map(([k, v]) => [k, t(v)])} />{tab === 'amal' && <p className="mute">{t('এই নোট শুধু উস্তাদ ও অভিভাবক দেখেন।')}</p>}{tab === 'reading' && last.size > 0 && <Part title={t('কে কত দূর')}><div className="rooms">{[...last.values()].filter((r) => r.data.percent).slice(-40).map((r) => <a key={r.uuid} {...to(`/student/${r.data.student}`)}><b>{one('students', r.data.student)?.name}</b><span>{t(r.data.topic)}, {n(r.data.percent)}%</span><Bar part={r.data.percent} of={100} /></a>)}</div></Part>}{tab ? <Register key={tab} kind={tab} /> : <Empty icon="book" title={t('এই অংশটি বন্ধ আছে')} />}</Page>
}
