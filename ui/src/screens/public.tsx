import { useEffect, useState, type ReactNode } from 'react'
import { get, post, ROOT, SITE } from '../lib/api'
import { native } from '../lib/native'
import { go, path, query, to, usePath } from '../lib/route'
import { colours, letters } from '../lib/theme'
import type { Letters, Row } from '../lib/types'
import { day, dayName, hour, made, moment, n, num, plain, t, taka } from '../lib/words'
import { Area, Field, Select, Text } from '../parts/form'
import { Icon } from '../parts/icons'
import { Asked, Btn, Empty, Mark, Part, submit, useAsk, useDo } from '../parts/ui'
import { ResultView } from './family'
import { ComplaintForm } from './office'

/** Pages everybody can open. Nothing about a child is here but a name on a paper that somebody holds in the hand. */
export default function Public() {
  const at = usePath().split('?')[0], [, kind, id] = at.split('/')
  if (kind === 'r') return <Check url={`public/receipt/${id}`}>{(x) => <Receipt x={x.receipt} />}</Check>
  if (kind === 'v') return <Check url={`public/document/${id}`}>{(x) => <Paper x={x.document} />}</Check>
  if (kind === 'm') return <Check url={`public/marksheet/${id}`}>{(x) => <Marks x={x.marksheet} />}</Check>
  if (kind === 'c') return <Check url={`public/card/${id}`}>{(x) => <Part title={t('আইডি কার্ড')}>{x.card.good ? <Mark is="good">{t('কার্ডটি চালু আছে')}</Mark> : <Mark is="bad">{t('কার্ডটি এখন চালু নেই')}</Mark>}<p>{t('নাম বা ছবি এখানে দেখানো হয় না। দরকার হলে প্রতিষ্ঠানে ফোন করুন।')}</p></Part>}</Check>
  return <Site slug={SITE ?? id} base={SITE ? '' : `/s/${id}`} />
}
function dress(i: Row) { letters(i.letters as Letters); colours(getComputedStyle(document.documentElement).getPropertyValue('--main').trim() || '#2A3150', i.families[0]) }
const Head = ({ i }: { i: Row }) => <header className="sitehead">{i.logo && <img src={i.logo} alt="" />}<div><h1>{i.name}</h1>{i.name_ar && <p lang="ar" dir="rtl">{i.name_ar}</p>}<p>{[i.address, i.phone && n(i.phone)].filter(Boolean).join(' · ')}</p></div></header>
function Check({ url, children }: { url: string; children: (x: Row) => ReactNode }) {
  const a = useAsk(() => get(url), [url]), i = (a.data as Row | undefined)?.institute
  useEffect(() => { if (i) { dress(i); document.title = i.name } }, [i])
  return <main className="page site"><Asked of={a} lines={3}>{(x) => <><Head i={(x as Row).institute} />{children(x as Row)}</>}</Asked></main>
}
const Line = ({ a, b }: { a: ReactNode; b: ReactNode }) => <li><div className="line"><span>{a}</span><b>{b}</b></div></li>
const Receipt = ({ x }: { x: Row }) => <Part title={t('রসিদ নম্বর {0}', n(x.no))} does={x.cancelled ? <Mark is="bad">{t('বাতিল')}</Mark> : <Mark is="good">{t('আসল রসিদ')}</Mark>}><ul className="lines">{x.name && <Line a={t('নাম')} b={x.name} />}<Line a={t('তারিখ')} b={day(x.day)} />{x.fund && <Line a={t('ফান্ড')} b={t(x.fund)} />}{x.lines.map((l: Row, j: number) => <Line key={j} a={<>{made(l.label)}{l.name && l.name !== x.name && <small>{l.name}</small>}</>} b={taka(l.amount)} />)}<Line a={t('মোট')} b={taka(x.total)} /><Line a={t('মাধ্যম')} b={t(x.account)} /></ul>{x.note && <p>{x.note}</p>}</Part>
const Paper = ({ x }: { x: Row }) => <Part title={t(x.type)} does={x.cancelled ? <Mark is="bad">{t('বাতিল')}</Mark> : <Mark is="good">{t('আসল কাগজ')}</Mark>}><ul className="lines"><Line a={t('নম্বর')} b={n(x.no)} /><Line a={t('নাম')} b={x.name} />{x.group && <Line a={t('শ্রেণি বা ব্যাচ')} b={x.group} />}<Line a={t('তারিখ')} b={day(x.day)} /></ul></Part>
const Marks = ({ x }: { x: Row }) => <Part title={x.exam} does={<Mark is="good">{t('আসল নম্বরপত্র')}</Mark>}><ul className="lines"><Line a={t('নাম')} b={x.name} /><Line a={t('রোল')} b={n(x.roll)} /><Line a={t('মোট নম্বর')} b={`${num(x.total)}/${num(x.full)}`} />{x.gpa !== null && <Line a="GPA" b={num(x.gpa)} />}{x.grade && <Line a={t('গ্রেড')} b={t(x.grade)} />}</ul></Part>

function Site({ slug, base }: { slug: string; base: string }) {
  const a = useAsk(() => get(`public/site/${slug}`), [slug]), now = path().slice(base.length).replace(/^\//, ''), i = (a.data as Row | undefined)?.institute
  useEffect(() => { const x = a.data as Row | undefined; if (x) { colours(x.brand.colours.main, x.institute.families[0]); letters(x.institute.letters); document.title = x.institute.name } }, [a.data])
  return <main className="page site"><Asked of={a}>{(x) => { const { site: s } = x as Row, link = (p: string, name: string) => <a {...to(`${base}${p}` || '/')} className={now === p.slice(1) ? 'now' : ''}>{name}</a>
    return <><Head i={i!} /><nav className="sitenav">{link('', t('পরিচিতি'))}{s.admission && link('/apply', t('ভর্তি'))}{s.result && link('/result', t('ফল'))}{s.safety && link('/safety', t('অভিযোগ'))}</nav>
      {now === 'apply' && s.admission ? <Apply slug={slug} s={s} coaching={i!.families.includes('coaching')} /> : now === 'result' && s.result ? <Result slug={slug} s={s} /> : now === 'safety' && s.safety ? <Tell slug={slug} /> : <Front slug={slug} base={base} s={s} />}</> }}</Asked></main>
}
const photo = (slug: string, id: string) => `${ROOT}/api/public/photo/${slug}/${id}`
function Front({ slug, base, s }: { slug: string; base: string; s: Row }) {
  return <>{s.about && <Part><p className="lead">{s.about}</p></Part>}{s.head_word && <Part title={t('প্রতিষ্ঠান প্রধানের কথা')}><p className="lead">{s.head_word}</p></Part>}
    {s.courses.length > 0 && <Part title={t('কোর্স ও ব্যাচ')}>{s.courses.map((c: Row) => <article key={c.uuid} className="course"><h3>{c.name}</h3><p>{[t(c.type), c.months && t('{0} মাস', n(c.months)), c.fee && taka(c.fee)].filter(Boolean).join(' · ')}</p>{c.about && <p>{c.about}</p>}<ul className="lines">{c.batches.map((b: Row) => <li key={b.uuid}><div className="line"><span><b>{b.name}</b><small>{b.times.map((x: Row) => `${dayName(+x.day)} ${hour(x.from)}`).join(', ')}{b.teacher && ` · ${b.teacher}`}{b.starts_on && ` · ${t('শুরু {0}', day(b.starts_on, false))}`}</small></span>{b.free !== null && <Mark is={b.free > 0 ? 'good' : 'none'}>{b.free > 0 ? t('{0}টি আসন ফাঁকা', n(b.free)) : t('আসন নেই')}</Mark>}{s.admission && <Btn small onClick={() => go(`${base}/apply?batch=${b.uuid}`)}>{t('ভর্তি')}</Btn>}</div></li>)}</ul></article>)}</Part>}
    {s.notices.length > 0 && <Part title={t('নোটিশ')}><ul className="lines">{s.notices.map((x: Row, j: number) => <li key={j}><details><summary className="line"><span><b>{x.title}</b><small>{day(x.day)}</small></span></summary><p style={{ whiteSpace: 'pre-line' }}>{x.body}</p></details></li>)}</ul></Part>}
    {s.teachers.length > 0 && <Part title={t('শিক্ষক')}><div className="faces">{s.teachers.map((x: Row, j: number) => <div key={j}>{x.photo ? <img src={photo(slug, x.photo)} alt="" loading="lazy" /> : <Icon name="person" size={44} />}<b>{x.name}</b><small>{[x.title, x.degree].filter(Boolean).join(', ')}</small></div>)}</div></Part>}
    {s.success.length > 0 && <Part title={t('সাফল্য')}><div className="faces">{s.success.map((x: Row, j: number) => <div key={j}>{x.photo && <img src={photo(slug, x.photo)} alt="" loading="lazy" />}<b>{x.name}</b><small>{x.text}, {n(x.year)}</small></div>)}</div></Part>}
    {s.gallery.length > 0 && <Part title={t('গ্যালারি')}><div className="gallery">{s.gallery.map((x: Row, j: number) => <figure key={j}><img src={photo(slug, x.file)} alt={x.title} loading="lazy" /><figcaption>{x.title}</figcaption></figure>)}</div></Part>}
    <div className="row">{s.map && <Btn icon="globe" onClick={() => void native.open(s.map)}>{t('ম্যাপে দেখুন')}</Btn>}{s.facebook && <Btn icon="link" onClick={() => void native.open(s.facebook)}>Facebook</Btn>}{s.youtube && <Btn icon="play" onClick={() => void native.open(s.youtube)}>YouTube</Btn>}</div></>
}
function Apply({ slug, s, coaching }: { slug: string; s: Row; coaching: boolean }) {
  const batches = s.courses.flatMap((c: Row) => c.batches.map((b: Row) => [b.uuid, `${c.name}, ${b.name}`])) as [string, string][], [d, set] = useState<Row>({}), [batch, setBatch] = useState(query().get('batch') ?? ''), [trap, setTrap] = useState(''), [no, setNo] = useState(''), { run, busy } = useDo(), lead = coaching && !!batch
  if (no) return <Part title={t('আবেদন জমা হয়েছে')}><p>{t('আবেদন নম্বরটি লিখে রাখুন। প্রতিষ্ঠান থেকে ফোন করা হবে।')}</p><p className="big">{no}</p></Part>
  const x = (k: string, v: string) => set({ ...d, [k]: v })
  return <Part title={t('ভর্তির আবেদন')}><form className="stack" onSubmit={submit(() => void run(async () => { const r = await post(`public/apply/${slug}`, { data: { ...d, phone: plain(d.phone ?? '') }, ...(lead ? { batch } : {}), website: trap }); setNo(r.no); return r }))}>
    {batches.length > 0 && <Field label={t('কোন ব্যাচ')}><Select value={batch} set={setBatch} none={t('এখনো ঠিক করিনি')} all={batches} /></Field>}<Field label={t('শিক্ষার্থীর নাম')} need><Text required value={d.name} set={(v) => x('name', v)} /></Field>
    {lead ? <Field label={t('কোন শ্রেণিতে পড়ে')}><Text value={d.level} set={(v) => x('level', v)} /></Field> : <>{s.groups.length > 0 && <Field label={t('কোন শ্রেণি বা জামাতে')} need><Select required value={d.group} set={(v) => x('group', v)} none={t('বাছুন')} all={s.groups.map((g: Row) => [g.uuid, g.name])} /></Field>}<Field label={t('জন্ম তারিখ')}><input type="date" value={d.born_on ?? ''} onChange={(e) => x('born_on', e.target.value)} /></Field><Field label={t('অভিভাবকের নাম')} need><Text required value={d.guardian} set={(v) => x('guardian', v)} /></Field></>}
    <Field label={t('মোবাইল')} need><Text required type="tel" value={d.phone} set={(v) => x('phone', v)} /></Field>{!lead && <Field label={t('ঠিকানা')}><Area rows={2} value={d.address} set={(v) => x('address', v)} /></Field>}<input className="trap" tabIndex={-1} autoComplete="off" aria-hidden="true" name="website" value={trap} onChange={(e) => setTrap(e.target.value)} /><Btn type="submit" kind="main" busy={busy}>{t('আবেদন পাঠান')}</Btn></form></Part>
}
/** Class, roll and the secret PIN. There is no search by name. */
function Result({ slug, s }: { slug: string; s: Row }) {
  const [d, set] = useState<Row>({ exam: s.exams[0]?.uuid ?? '', group: '', roll: '', pin: '' }), [r, setR] = useState<Row | null>(null), { run, busy } = useDo(), e = s.exams.find((x: Row) => x.uuid === d.exam)
  if (!s.exams.length) return <Empty icon="exam" title={t('এখনো কোনো ফল প্রকাশ হয়নি')} />
  return <><Part title={t('ফল দেখুন')}><form className="stack" onSubmit={submit(() => void run(async () => { const x = await post(`public/result/${slug}`, { ...d, roll: +plain(d.roll), pin: plain(d.pin) }); setR(x.result); return x }))}><Field label={t('পরীক্ষা')}><Select value={d.exam} set={(exam) => { set({ ...d, exam, group: '' }); setR(null) }} all={s.exams.map((x: Row) => [x.uuid, x.name])} /></Field><Field label={t('শ্রেণি বা ব্যাচ')} need><Select required value={d.group} set={(group) => set({ ...d, group })} none={t('বাছুন')} all={(e?.groups ?? []).map((g: Row) => [g.uuid, g.name])} /></Field><Field label={t('রোল')} need><Text required inputMode="numeric" value={d.roll} set={(roll) => set({ ...d, roll })} /></Field><Field label={t('গোপন পিন')} hint={t('প্রবেশপত্রে বা প্রতিষ্ঠান থেকে পাওয়া ৬ সংখ্যা')} need><Text required inputMode="numeric" maxLength={6} value={d.pin} set={(pin) => set({ ...d, pin })} /></Field><Btn type="submit" kind="main" busy={busy}>{t('ফল দেখুন')}</Btn></form></Part>{r && <Part title={`${r.exam}, ${t('রোল')} ${n(plain(d.roll))}`}><ResultView r={r} /></Part>}</>
}
function Tell({ slug }: { slug: string }) {
  const [code, setCode] = useState(''), [more, setMore] = useState(''), [got, setGot] = useState<Row | null>(null), { run, busy } = useDo(), ask = (body?: string) => run(async () => { const r = await post(`public/complaint/${slug}`, { track: code.trim(), body }); setGot(r); setMore(''); return r })
  return <><Part title={t('গোপন অভিযোগ')}><ComplaintForm send={(d) => post(`public/complain/${slug}`, d)} /></Part><Part title={t('আগের অভিযোগের উত্তর')}><form className="stack" onSubmit={submit(() => void ask())}><Field label={t('অভিযোগের নম্বর')}><Text required value={code} set={setCode} /></Field><Btn type="submit" busy={busy}>{t('দেখুন')}</Btn></form>{got && <div className="stack"><ul className="talk">{got.steps.map((x: Row, j: number) => <li key={j} className={x.mine ? 'mine' : ''}><small>{moment(x.at)}</small><p>{x.body}</p></li>)}</ul>{!got.steps.length && <p className="mute">{t('এখনো উত্তর আসেনি')}</p>}<Area aria-label={t('আরও কিছু জানান')} placeholder={t('আরও কিছু জানান')} value={more} set={setMore} /><Btn icon="send" busy={busy} disabled={!more.trim()} onClick={() => ask(more)}>{t('পাঠান')}</Btn></div>}</Part></>
}
