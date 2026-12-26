import { lazy, Suspense, useEffect, useState, type ComponentType } from 'react'
import { APP, get, HERE, post, ROOT } from '../lib/api'
import { useMe, role } from '../lib/me'
import { native, whatsapp } from '../lib/native'
import { to, usePath } from '../lib/route'
import { all, flush, keepLogin, kept_, net, records, waiting, wipe } from '../lib/store'
import type { Row } from '../lib/types'
import { day, moment, n, t } from '../lib/words'
import { Icon } from '../parts/icons'
import { Guard, Asked, Btn, Empty, Loading, Page, Sheet, useAsk, useOver } from '../parts/ui'
import { bottom, ways } from './nav'
import { Institutes } from './institutes'

/** One screen of a file, loaded when it is opened. */
const part = <T extends object>(load: () => Promise<T>, name: keyof T) => lazy(() => load().then((m) => ({ default: m[name] as unknown as ComponentType<{ id?: string }> })))
const S = {
  today: () => import('./today'), attendance: () => import('./attendance'), students: () => import('./students'), fees: () => import('./fees'), money: () => import('./money'), groups: () => import('./groups'), learn: () => import('./learn'), exams: () => import('./exams'), omr: () => import('./omr'), hifz: () => import('./hifz'), kg: () => import('./kg'), hostel: () => import('./hostel'), coaching: () => import('./coaching'), staff: () => import('./staff'), records: () => import('./records'), talks: () => import('./talks'), office: () => import('./office'), reports: () => import('./reports'), settings: () => import('./settings'), website: () => import('./website'), help: () => import('./help'), funds: () => import('./funds'), documents: () => import('./documents'), life: () => import('./life'),
}
const pages: Record<string, ComponentType<{ id?: string }>> = {
  '': part(S.today, 'Today'), attendance: part(S.attendance, 'Attendance'), scan: part(S.attendance, 'Scan'), students: part(S.students, 'Students'), student: part(S.students, 'Student'), join: part(S.students, 'Join'), import: part(S.students, 'Import'), admission: part(S.students, 'Admission'), promote: part(S.students, 'Promote'),
  fees: part(S.fees, 'Fees'), collect: part(S.fees, 'Collect'), bills: part(S.fees, 'Bills'), receipts: part(S.fees, 'Receipts'), money: part(S.money, 'Money'), store: part(S.money, 'Store'), committee: part(S.reports, 'Committee'), funds: part(S.funds, 'Funds'),
  groups: part(S.groups, 'Groups'), group: part(S.groups, 'Group'), routine: part(S.learn, 'Routine'), lessons: part(S.learn, 'Lessons'), study: part(S.learn, 'Study'), questions: part(S.exams, 'Questions'), exams: part(S.exams, 'Exams'), exam: part(S.exams, 'Exam'), marks: part(S.exams, 'Marks'), mcq: part(S.omr, 'Mcq'), omr: part(S.omr, 'Omr'),
  hifz: part(S.hifz, 'Hifz'), noorani: part(S.hifz, 'Noorani'), pickup: part(S.kg, 'Pickup'), care: part(S.kg, 'Care'), hostel: part(S.hostel, 'Hostel'), board: part(S.coaching, 'Board'), leads: part(S.coaching, 'Leads'), shares: part(S.coaching, 'Shares'), closure: part(S.coaching, 'Closure'), extra: part(S.coaching, 'Extra'),
  staff: part(S.staff, 'Staff'), member: part(S.staff, 'Person'), records: part(S.records, 'Records'), notices: part(S.office, 'Notices'), messages: part(S.office, 'Messages'), approvals: part(S.office, 'Approvals'), safety: part(S.office, 'Safety'), meetings: part(S.office, 'Meetings'), talks: part(S.talks, 'Talks'), talk: part(S.talks, 'Talk'), qna: part(S.talks, 'Qna'),
  gate: part(S.life, 'Gate'), transport: part(S.life, 'Transport'), library: part(S.life, 'Library'), clubs: part(S.life, 'Clubs'), documents: part(S.documents, 'Documents'), reports: part(S.reports, 'Reports'), report: part(S.reports, 'Report'), settings: part(S.settings, 'Settings'), website: part(S.website, 'Website'), help: part(S.help, 'Help'),
}

export function News({ close }: { close: () => void }) {
  const a = useAsk(() => get('news'), [])
  return <Sheet title={t('খবর')} close={close}><Asked of={a}>{(d: Row) => d.news.length ? <ul className="lines">{d.news.map((x: Row) => <li key={x.id}><a {...to(x.link ?? '/')} onClickCapture={close}><span><b>{x.title}</b><small>{x.body}</small><small>{moment(x.created_at)}</small></span></a></li>)}</ul> : <Empty icon="bell" title={t('নতুন কোনো খবর নেই')} />}</Asked></Sheet>
}
/** The lines under the head of the page: no internet, work that waits, a package that ends. */
export function Strips() {
  const { me } = useMe(), left = waiting().length, end = me.access?.ends_at, days = end ? Math.ceil((Date.parse(end) - Date.now()) / 864e5) : null, plans = () => void native.open(me.plans_url)
  return <>
    {!net.on && <div className="strip" role="status"><Icon name="nocloud" size={18} />{t('ইন্টারনেট নেই। কাজ ফোনে জমা থাকছে।')}{left ? ` ${t('{0}টি পাঠানো বাকি।', n(left))}` : ''}</div>}
    {net.on && left > 0 && <div className="strip" role="status"><Icon name="cloud" size={18} />{t('{0}টি কাজ পাঠানো হচ্ছে', n(left))}<button onClick={() => void flush()}>{t('এখনই পাঠান')}</button></div>}
    {me.suspended ? <div className="strip bad">{t('অ্যাকাউন্টটি সাময়িক বন্ধ আছে। সাপোর্টে যোগাযোগ করুন।')}</div> : !me.running && me.access ? <div className="strip bad"><Icon name="warn" size={18} />{t('প্যাকেজের মেয়াদ নেই। পুরনো সব দেখা ও ডাউনলোড করা যাবে, নতুন লেখা বন্ধ।')}<button onClick={plans}>{t('প্যাকেজ নিন')}</button></div>
      : days !== null && days <= me.warn_days && me.access ? <div className="strip"><Icon name="clock" size={18} />{t('প্যাকেজের মেয়াদ {0} পর্যন্ত।', day(end))}<button onClick={plans}>{t('নবায়ন করুন')}</button></div> : null}
  </>
}
export default function Shell() {
  const m = useMe(), { me, door, i } = m, at = usePath().split('?')[0]
  const [name, ...rest] = at.slice(1).split('/'), Now = pages[name]
  const [narrow, setNarrow] = useState(localStorage.getItem('narrow') === '1'), [news, setNews] = useState(false), [places, setPlaces] = useState(false), [fresh, setFresh] = useState(false)
  useEffect(() => { const f = (e: Event) => setFresh(String((e as CustomEvent).detail ?? '') > (localStorage.getItem('news') ?? '') && !!(e as CustomEvent).detail); addEventListener('news', f); return () => removeEventListener('news', f) }, [])
  useEffect(() => { const f = (e: Event) => { const id = (e as CustomEvent).detail; if (news && id) localStorage.setItem('news', String(id)) }; addEventListener('news', f); return () => removeEventListener('news', f) }, [news])
  const list = ways(m), b = bottom(m), logo = i.logo ?? door.brand.pictures.icon ?? door.brand.pictures.mark
  const count: Record<string, number> = { '/approvals': all('approvals').filter((a) => a.state === 'waiting' && a.needs > (a.votes?.length ?? 0)).length * (m.can('approve') ? 1 : 0) + all('conflicts').filter((c) => !c.fixed_at).length + (m.can('fees') ? records('claim').filter((r) => r.state === 'waiting').length : 0) }
  const link = (x: { at: string; name: string; icon: string }, cls = '') => <a key={x.at} {...to(x.at)} className={`${cls}${x.at === (at === '/' ? '/' : `/${name}`) || x.at === at ? ' now' : ''}`} title={narrow ? t(x.name) : undefined}><Icon name={x.icon} /><span>{t(x.name)}</span>{count[x.at] ? <b>{n(count[x.at])}</b> : null}</a>
  const owner = me.member.role === 'owner'
  return <div className={`shell${narrow ? ' narrow' : ''}`}>
    <aside className="side"><button className="brand" onClick={() => setPlaces(true)}><img src={logo} alt="" /><b>{i.name}</b></button><nav aria-label={t('মেনু')}>{list.map((g) => <div key={g.title}><h2>{t(g.title)}</h2>{g.list.map((x) => link(x))}</div>)}</nav>
      <button className="fold" aria-label={narrow ? t('মেনু বড় করুন') : t('মেনু ছোট করুন')} title={narrow ? t('মেনু বড় করুন') : t('মেনু ছোট করুন')} onClick={() => { localStorage.setItem('narrow', narrow ? '0' : '1'); setNarrow(!narrow) }}><Icon name={narrow ? 'right' : 'left'} /></button></aside>
    <div>
      <div className="bar1"><button className="who" onClick={() => setPlaces(true)}><img src={logo} alt="" /><b>{i.name}</b></button><a {...to('/students?find=1')} aria-label={t('খুঁজুন')}><Icon name="search" /></a><button aria-label={t('খবর')} onClick={() => { setNews(true); setFresh(false); get('pulse').then((p) => localStorage.setItem('news', String(p.news ?? '')), () => {}) }}><Icon name="bell" />{fresh && <b className="dot">!</b>}</button><button className="deskonly" onClick={() => setPlaces(true)} aria-label={t('আমার অ্যাকাউন্ট')}><Icon name="person" /></button></div>
      <Strips />
      <Guard key={at}><Suspense fallback={<main className="page"><Loading /></main>}>{name === 'more' ? <Page title={t('সব মেনু')}><div className="menu">{list.map((g) => <section key={g.title}><h2>{t(g.title)}</h2><nav>{g.list.map((x) => link(x))}</nav></section>)}</div></Page> : Now ? <Now key={at} id={rest[0] ? decodeURIComponent(rest[0]) : undefined} /> : <Page title={t('পাতাটি নেই')}><Empty icon="search" title={t('এই ঠিকানায় কিছু নেই। মেনু থেকে বেছে নিন।')} /></Page>}</Suspense></Guard>
    </div>
    <nav className="bottom" aria-label={t('নিচের মেনু')}>{link({ at: '/', name: 'আজ', icon: 'today' })}{b.left && link(b.left)}{b.mid && link(b.mid, 'do')}{b.right && link(b.right)}{link({ at: '/more', name: 'আরও', icon: 'menu' })}</nav>
    {news && <News close={() => setNews(false)} />}
    {places && <Sheet title={me.member.name} close={() => setPlaces(false)}><p className="mute">{role(me.member.role)} · {t('কোড')} <b>{i.code}</b></p>{owner && <Institutes />}<div className="stack tight"><a className="btn" {...to('/settings')} onClickCapture={() => setPlaces(false)}><Icon name="cog" size={20} /><span>{t('সেটিংস')}</span></a>{door.support.support_whatsapp && <Btn icon="message" onClick={() => void whatsapp(door.support.support_whatsapp, `${i.name} (${i.code}): `)}>{t('GeckoX সাপোর্ট')}</Btn>}<Leave /></div></Sheet>}
  </div>
}
export function Leave() {
  const left = waiting().length, { ask } = useOver()
  async function leave() {
    if (left && !await ask(t('{0}টি কাজ এখনো পাঠানো হয়নি। বের হলে সেগুলো মুছে যাবে। তবু বের হবেন?', n(left)), t('বের হন'), true)) return
    await post('session/leave', { end: await kept_('push') }).catch(() => {})
    if (APP) void native.news(ROOT, null)
    await wipe(true); await keepLogin(null)
    location.assign(`${HERE}/`)
  }
  return <Btn icon="out" kind="danger" onClick={() => void leave()}>{t('বের হন')}</Btn>
}
