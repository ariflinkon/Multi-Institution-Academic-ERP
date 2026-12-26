import { useCallback, useEffect, useRef, useState } from 'react'
import { get } from '../lib/api'
import { groupName, inGroup, useMe } from '../lib/me'
import { BN, gray, LETTERS, piece, answerAt, read, rollAt, setAt, type Read } from '../lib/omr'
import { omrPage, questionPage } from '../lib/papers'
import { print } from '../lib/print'
import { go } from '../lib/route'
import { act, all, one, upload, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { n, num, t } from '../lib/words'
import { Field, Num, Photo, Select, Text, Yes } from '../parts/form'
import { Icon } from '../parts/icons'
import { Maths } from '../parts/maths'
import { Asked, Bar, Btn, Empty, LinkBtn, Mark, Page, Part, Seg, Sheet, Table, Tabs, useAsk, useDo, useOver } from '../parts/ui'

const ofPaper = (p: Row) => { const e = one('exams', p.exam), ids = [...new Set([p.group, ...(p.data?.groups ?? []), ...(e?.data.groups ?? [])].filter(Boolean))] as string[]; return ids.flatMap((g) => inGroup(g, ['active'])) }
/** Choices: questions and key, sets, printed OMR sheets, the online test, and what most people got wrong. */
export function Mcq({ id }: { id?: string }) {
  const { me } = useMe(), p = one('papers', id), e = one('exams', p?.exam), [tab, setTab] = useState('q'), old: Row = p?.data ?? {}, [qs, setQs] = useState<Row[]>(old.questions ?? []), [d, set] = useState<Row>({ sets: Object.keys(old.sets ?? { ক: 1 }).length, each: old.each ?? 1, minus: old.minus ?? 0, online: old.online ?? false, open: old.open ?? '', shut: old.shut ?? '', minutes: p?.minutes ?? null, shuffle: old.shuffle ?? false }), [dirty, setDirty] = useState(false), [names, setNames] = useState(true), { run, busy } = useDo(), { say, ask } = useOver(), picked: string[] = JSON.parse(sessionStorage.getItem('picked') ?? '[]')
  if (!p || !e) return <Page title="MCQ" up="/exams"><Empty icon="omr" title={t('পরীক্ষা পাওয়া যায়নি')} /></Page>
  const shut = e.state === 'published', people = ofPaper(p), tries = all('attempts').filter((a) => a.paper === p.uuid && a.state === 'done'), up = (x: Row) => { set({ ...d, ...x }); setDirty(true) }, put = (list: Row[]) => { setQs(list); setDirty(true) }, sheet = [30, 50, 100].find((k) => k >= qs.length) ?? 100
  const bring = (ids: string[]) => { put([...qs.filter((q) => !q.q || !ids.includes(q.q)), ...ids.map((u) => one('records', u)).filter((r) => r?.data.answer).map((r) => ({ q: r!.uuid, key: LETTERS[BN.indexOf(r!.data.answer)], chapter: r!.data.chapter }))]); sessionStorage.removeItem('picked') }
  async function save() { if (qs.some((q) => !q.key)) return say(t('সব প্রশ্নের সঠিক উত্তর দিন।'), true); if (await run(() => act('paper.mcq', { paper: p!.uuid, questions: qs, sets: d.sets, each: +d.each, minus: +(d.minus || 0), online: !!d.online, open: d.open ? new Date(d.open).toISOString() : null, shut: d.shut ? new Date(d.shut).toISOString() : null, minutes: d.minutes ? +d.minutes : null, groups: e!.data.groups, shuffle: !!d.shuffle }), t('সেভ হয়েছে'))) setDirty(false) }
  const local = (x: string) => { if (!x) return ''; const q = new Date(x); return Number.isNaN(+q) ? x : new Date(+q - q.getTimezoneOffset() * 6e4).toISOString().slice(0, 16) }
  const paperOf = (s: string) => { const order = (old.sets?.[s] ?? []) as [number, string][]; return order.map(([k]) => ({ ...(one('records', old.questions[k - 1]?.q)?.data ?? { text: t('প্রশ্ন {0}', n(k)) }) })) }
  return <Page wide={tab === 'q'} title={p.name} up={`/exam/${e.uuid}`} sub={t('{0}টি প্রশ্ন · {1} জন {student}', n(qs.length), n(people.length))} actions={<>{old.sets && <LinkBtn at={`/omr/${p.uuid}`} kind="main" icon="scan">{t('শিট স্ক্যান')}</LinkBtn>}</>}>
    <Tabs now={tab} set={setTab} all={[['q', t('প্রশ্ন ও উত্তর')], ['print', t('ছাপা')], ['online', t('অনলাইন')], ['got', t('কে কত পেল'), tries.length], ['weak', t('কোথায় দুর্বল')]]} />
    {tab === 'q' && <>{shut && <div className="warnbox"><Icon name="lock" /><span>{t('ফল প্রকাশিত, তাই লক।')}</span></div>}<div className="row">{picked.length > 0 && <Btn kind="main" icon="down" onClick={() => bring(picked)}>{t('বাছা {0}টি প্রশ্ন আনুন', n(picked.length))}</Btn>}<LinkBtn at="/questions" icon="help">{t('প্রশ্ন ব্যাংক থেকে বাছুন')}</LinkBtn><span className="row"><small>{t('শুধু উত্তর দিয়ে (প্রশ্ন আলাদা কাগজে):')}</small>{[30, 50, 100].map((k) => <Btn key={k} small onClick={() => put(Array.from({ length: k }, (_, i) => qs[i] ?? { key: '' }))}>{n(k)}</Btn>)}</span></div>
      <Part><div className="fields"><div className="field"><span>{t('প্রশ্নের সেট')}</span><Seg now={d.sets} set={(sets) => up({ sets })} all={[[1, 'ক'], [2, 'ক-খ'], [3, 'ক-গ'], [4, 'ক-ঘ']]} /></div><Field label={t('প্রতি প্রশ্নে নম্বর')}><Num value={d.each} set={(each) => up({ each })} /></Field><Field label={t('ভুল হলে কাটা যাবে')}><Num value={d.minus} set={(minus) => up({ minus })} /></Field></div></Part>
      {qs.length > 0 && <ol className="qlist">{qs.map((q, i) => { const r = one('records', q.q)?.data; return <li key={i}><div className="row" style={{ flexWrap: 'nowrap', alignItems: 'start' }}><b>{n(i + 1)}.</b><span className="grow">{r ? <Maths text={r.text} /> : <Text aria-label={t('অধ্যায়')} placeholder={t('অধ্যায় (দুর্বলতা বের করতে)')} value={q.chapter} set={(chapter) => put(qs.map((o, j) => j === i ? { ...o, chapter } : o))} />}</span><Seg label={t('সঠিক উত্তর')} now={q.key} set={(key) => put(qs.map((o, j) => j === i ? { ...o, key } : o))} all={LETTERS.map((l, j) => [l as string, BN[j]])} /><Btn small kind="quiet" icon="cross" aria-label={t('সরান')} onClick={() => put(qs.filter((_, j) => j !== i))} /></div></li> })}</ol>}
      {!shut && qs.length > 0 && <div className="stick"><span className="grow">{t('পূর্ণমান')} <b>{num(qs.length * +d.each)}</b></span><Btn kind="main" busy={busy} disabled={!dirty} onClick={async () => { if (!tries.length || await ask(t('উত্তর বদলালে সবার নম্বর আবার হিসাব হবে। ঠিক আছে?'))) await save() }}>{t('সেভ করুন')}</Btn></div>}</>}
    {tab === 'print' && (old.sets ? <><Part title={t('OMR শিট')}><p>{t('{0} প্রশ্নের শিট। সাদা A4 কাগজে ১০০% মাপে ছাপুন, "fit to page" বন্ধ রাখুন।', n(sheet))}</p><Yes value={names} set={setNames}>{t('নাম ও রোল আগে থেকে ছাপা থাকবে')}</Yes><div className="row"><Btn kind="main" icon="print" busy={busy} onClick={() => run(async () => print(await omrPage(me, p, sheet, Object.keys(old.sets).length, names ? people.map((x) => ({ name: x.s.name, roll: x.e.roll })) : [{}]), me.letters))}>{names ? t('{0} জনের শিট', n(people.length)) : t('একটি খালি শিট')}</Btn></div></Part><Part title={t('প্রশ্নপত্র')}><div className="row">{Object.keys(old.sets).map((s) => <Btn key={s} icon="print" busy={busy} onClick={() => run(async () => print(await questionPage(me, { title: e.name, sub: p.name, set: Object.keys(old.sets).length > 1 ? s : undefined, minutes: p.minutes, full: +p.parts[0].full, note: +(old.minus ?? 0) > 0 ? t('প্রতিটি ভুল উত্তরে {0} নম্বর কাটা যাবে।', num(old.minus)) : undefined, two: true, questions: paperOf(s) }), me.letters))}>{t('সেট {0}', s)}</Btn>)}</div></Part></> : <Empty icon="omr" title={t('আগে প্রশ্ন ও উত্তর সেভ করুন')} />)}
    {tab === 'online' && <Part title={t('অ্যাপে অনলাইন পরীক্ষা')}><Yes value={d.online} set={(online) => up({ online })}>{t('{student} অ্যাপে এই পরীক্ষা দিতে পারবে')}</Yes>{d.online && <><div className="fields"><Field label={t('কখন খুলবে')}><Text type="datetime-local" value={local(d.open)} set={(open) => up({ open })} /></Field><Field label={t('কখন বন্ধ হবে')} hint={t('বন্ধ হওয়ার পর ব্যাখ্যাসহ সমাধান দেখাবে')}><Text type="datetime-local" value={local(d.shut)} set={(x) => up({ shut: x })} /></Field><Field label={t('কত মিনিট সময়')}><Num value={d.minutes} set={(minutes) => up({ minutes })} /></Field></div><Yes value={d.shuffle} set={(shuffle) => up({ shuffle })}>{t('একেকজনের কাছে প্রশ্ন এলোমেলো আসবে')}</Yes><small>{t('নেট চলে গেলেও উত্তর ফোনে থাকবে, নেট এলে জমা হবে।')}</small></>}<Btn kind="main" busy={busy} disabled={!dirty || !qs.length} onClick={save}>{t('সেভ করুন')}</Btn></Part>}
    {tab === 'got' && <Table rows={tries.slice().sort((a, b) => b.score - a.score)} empty={<Empty icon="omr" title={t('এখনো কোনো উত্তর আসেনি')} />} cols={[{ h: t('ক্রম'), c: (a) => n(1 + tries.filter((x) => +x.score > +a.score).length) }, { h: t('নাম'), m: 1, c: (a) => one('students', a.student)?.name }, { h: t('ঠিক / ভুল / ফাঁকা'), m: 2, c: (a) => `${t('ঠিক')} ${n(a.data?.right)}, ${t('ভুল')} ${n(a.data?.wrong)}, ${t('ফাঁকা')} ${n(a.data?.empty)}` }, { h: t('কীভাবে'), c: (a) => a.source === 'omr' ? `OMR, ${t('সেট')} ${a.data?.set}` : t('অনলাইন') }, { h: t('শিট'), c: (a) => a.data?.file ? <Photo id={a.data.file} /> : '' }, { h: t('নম্বর'), end: true, m: 3, c: (a) => <b>{num(a.score)}</b> }]} />}
    {tab === 'weak' && <Weak id={p.uuid} k={tries.length} />}
  </Page>
}
function Weak({ id, k }: { id: string; k: number }) {
  const a = useAsk(() => get(`weak/${id}`), [id, k])
  return <Asked of={a}>{(d: Row) => d.people ? <><Part title={t('অধ্যায় ধরে')}>{d.chapters.map((c: Row) => <div key={c.name} className="stack tight"><div className="row" style={{ justifyContent: 'space-between' }}><span>{t(c.name)} {c.percent < 50 && <Mark is="bad">{t('আবার পড়ান')}</Mark>}</span><b>{t('{0}% ঠিক', n(c.percent))}</b></div><Bar part={c.percent} of={100} is={c.percent < 50 ? 'bad' : c.percent < 70 ? 'mid' : 'good'} /></div>)}</Part><Part title={t('যে প্রশ্ন বেশিরভাগ ভুল করেছে')}><ul className="lines">{d.questions.filter((q: Row) => q.percent < 60).slice(0, 20).map((q: Row) => <li key={q.n}><div className="line"><span><b>{n(q.n)}.</b> <Maths text={q.text} /><small>{q.chapter}</small></span><Mark is="bad">{t('{0}/{1} জন পেরেছে', n(q.right), n(d.people))}</Mark></div></li>)}{!d.questions.some((q: Row) => q.percent < 60) && <li><p className="good">{t('কোনো প্রশ্ন বেশিরভাগের ভুল হয়নি।')}</p></li>}</ul></Part></> : <Empty icon="chart" title={t('উত্তর এলে এখানে দুর্বল অধ্যায় দেখা যাবে')} />}</Asked>
}

type Seen = { r: Read; img: ImageData; file: Blob }
/** The camera reads the printed sheet inside the phone, without internet. What is not certain is shown to the teacher; nothing is guessed. */
export function Omr({ id }: { id?: string }) {
  const p = one('papers', id), video = useRef<HTMLVideoElement>(null), canvas = useRef<HTMLCanvasElement | null>(null), [seen, setSeen] = useState<Seen | null>(null), [bad, setBad] = useState(''), [busy, setBusy] = useState(false), [last, setLast] = useState<{ name: string; score: number; id: string }[]>([]), [turn, again] = useState(0), { say } = useOver(), { run } = useDo(), sets = Object.keys(p?.data?.sets ?? {}).length, count = (p?.data?.questions ?? []).length, people = p ? ofPaper(p) : []
  useEffect(() => {
    let s: MediaStream | null = null, on = true
    void navigator.mediaDevices?.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1440 } } }).then((x) => { if (!on) { x.getTracks().forEach((q) => q.stop()); return } s = x; if (video.current) { video.current.srcObject = x; void video.current.play().catch(() => {}) } }, () => setBad(t('ক্যামেরার অনুমতি দিন, অথবা শিটের ছবি বেছে দিন।')))
    return () => { on = false; s?.getTracks().forEach((q) => q.stop()) }
  }, [turn])
  const finish = useCallback(async (x: Seen, student: string, set: string, answers: Record<number, string>) => {
    if (!p) return
    const u = uuid(), file = await upload(x.file, 'omr', u, student), r = await run((sure) => act('omr.save', { uuid: u, paper: p.uuid, student, roll: x.r.roll === null ? null : String(x.r.roll), set, answers, doubts: [], file, ...(sure ? { over: true } : {}) }), (y) => y.later ? t('ফোনে জমা হয়েছে') : t('{0} পেয়েছে {1}', one('students', student)?.name, num(y.score)))
    if (r) { const key = p.data.sets[set] as [number, string][]; let ok = 0, no = 0; key.forEach(([, good], i) => { const a = answers[i + 1]; if (a) { if (a === good) ok++; else no++ } }); setLast((o) => [{ id: u, name: one('students', student)?.name ?? '', score: Math.max(0, ok * +p.data.each - no * +(p.data.minus ?? 0)) }, ...o]); setSeen(null) }
  }, [p, run])
  if (!p || !sets) return <Page title={t('OMR দেখা')} up="/exams"><Empty icon="omr" title={t('আগে এই পরীক্ষার প্রশ্ন ও উত্তর সেভ করুন')}>{p && <LinkBtn at={`/mcq/${p.uuid}`}>{t('উত্তর দিন')}</LinkBtn>}</Empty></Page>
  async function look(src: CanvasImageSource, w: number, h: number) {
    setBusy(true); await new Promise((ok) => setTimeout(ok, 30))
    try {
      const c = canvas.current ??= document.createElement('canvas'), k = Math.min(1, 1700 / Math.max(w, h)); c.width = Math.round(w * k); c.height = Math.round(h * k)
      const g = c.getContext('2d', { willReadFrequently: true })!; g.drawImage(src, 0, 0, c.width, c.height)
      const img = g.getImageData(0, 0, c.width, c.height), r = read(gray(img.data, c.width, c.height), count, sets)
      if (!r) return say(t('শিটের চার কোনার কালো ঘর একসাথে দেখা যাচ্ছে না। আলোতে সোজা করে আবার তুলুন।'), true)
      const file = await new Promise<Blob>((ok) => c.toBlob((b) => ok(b!), 'image/jpeg', .72)), x = { r, img, file }, who = r.roll === null ? [] : people.filter((q) => q.e.roll === r.roll)
      // Only a sheet that is certain in everything goes on by itself.
      if (who.length === 1 && r.rollSure && r.set && r.setSure && !r.doubts.length) await finish(x, who[0].s.uuid, r.set, r.answers); else setSeen(x)
    } finally { setBusy(false) }
  }
  const pick = async (f?: File) => { if (!f) return; const b = await createImageBitmap(f, { imageOrientation: 'from-image' }).catch(() => null); if (b) await look(b, b.width, b.height); else say(t('ছবিটি খোলা যায়নি।'), true) }
  return <Page title={t('OMR দেখা')} up={`/mcq/${p.uuid}`} sub={`${p.name} · ${t('{0} জন দেখা হয়েছে', n(all('attempts').filter((a) => a.paper === p.uuid).length))}`}>
    {bad ? <div className="empty"><Icon name="camera" size={40} /><p>{bad}</p><Btn onClick={() => { setBad(''); again(turn + 1) }}>{t('আবার চেষ্টা করুন')}</Btn></div> : <div className="omrcam"><video ref={video} muted playsInline /><i className="hintbox a4" /></div>}
    <p className="mute">{t('চার কোনার কালো ঘর যেন ছবির ভেতরে থাকে। ছায়া না পড়লে ভালো।')}</p><div className="row">{!bad && <Btn kind="main" icon="camera" wide busy={busy} onClick={() => { const v = video.current; if (v?.videoWidth) void look(v, v.videoWidth, v.videoHeight) }}>{t('শিট দেখুন')}</Btn>}<label className="btn"><Icon name="upload" /><span>{t('শিটের ছবি বাছুন')}</span><input hidden type="file" accept="image/*" multiple onChange={async (e) => { for (const f of Array.from(e.target.files ?? []).slice(0, 1)) await pick(f); e.target.value = '' }} /></label></div>
    {last.length > 0 && <Part title={t('এইমাত্র দেখা')}><ul className="lines">{last.map((x) => <li key={x.id}><div className="line"><span>{x.name}</span><b>{num(x.score)}</b></div></li>)}</ul></Part>}<Btn onClick={() => go(`/mcq/${p.uuid}`)}>{t('সব নম্বর দেখুন')}</Btn>
    {seen && <Doubts x={seen} p={p} people={people} sets={sets} close={() => setSeen(null)} done={finish} />}
  </Page>
}
function Crop({ x, at, w, h, zoom = 7, label }: { x: Seen; at: [number, number]; w: number; h: number; zoom?: number; label: string }) {
  const ref = useRef<HTMLCanvasElement>(null)
  useEffect(() => { const p = piece(x.img, x.r.k, at[0], at[1], w, h, zoom), c = ref.current!; c.width = p.width; c.height = p.height; c.getContext('2d')!.putImageData(p, 0, 0) }, [x, at[0], at[1]]) // eslint-disable-line react-hooks/exhaustive-deps
  return <canvas ref={ref} className="crop" role="img" aria-label={label} />
}
function Doubts({ x, p, people, sets, close, done }: { x: Seen; p: Row; people: { e: Row; s: Row; g: Row }[]; sets: number; close: () => void; done: (x: Seen, student: string, set: string, a: Record<number, string>) => Promise<void> }) {
  const { r } = x, same = people.filter((q) => q.e.roll === r.roll), [who, setWho] = useState(r.rollSure && same.length === 1 ? same[0].s.uuid : ''), [set, setSet] = useState(r.setSure ? r.set ?? '' : ''), [a, setA] = useState<Record<number, string>>({}), left = r.doubts.filter((d) => a[d.n] === undefined).length, [busy, setBusy] = useState(false), taken = all('attempts').some((q) => q.paper === p.uuid && q.student === who)
  return <Sheet wide title={t('একটু দেখে দিন')} close={close} foot={<Btn kind="main" busy={busy} disabled={!who || !set || left > 0} onClick={async () => { setBusy(true); const out = { ...r.answers }; for (const [k, v] of Object.entries(a)) if (v) out[+k] = v; else delete out[+k]; await done(x, who, set, out); setBusy(false) }}>{left ? t('আরও {0}টি বাকি', n(left)) : t('ঠিক আছে, সেভ করুন')}</Btn>}>
    <p className="mute">{t('মেশিন যেটা নিশ্চিত নয়, সেটা আপনি ঠিক করবেন।')}</p>
    <Part title={t('রোল')}><Crop x={x} at={[rollAt(0, 0)[0] - 5, rollAt(0, 0)[1] - 4]} w={DIG} h={60} zoom={4} label={t('শিটের রোলের ঘর')} /><Field label={who ? t('রোল {0}', n(r.roll ?? '?')) : r.roll === null ? t('রোল পড়া যায়নি, নাম বাছুন') : same.length > 1 ? t('এই রোলে একাধিক জন, নাম বাছুন') : t('রোল {0} তালিকায় নেই বা নিশ্চিত নয়, নাম বাছুন', n(r.roll))}><Select value={who} set={setWho} none={t('বাছুন')} all={people.map((q) => [q.s.uuid, `${n(q.e.roll)} ${q.s.name} (${groupName(q.g)})`])} /></Field>{taken && <Mark is="mid">{t('এর একটি শিট আগেই দেখা হয়েছে')}</Mark>}</Part>
    {(!r.setSure || !r.set) && <Part title={t('সেট')}><Crop x={x} at={[setAt(0)[0] - 5, setAt(0)[1] - 5]} w={sets * 9 + 3} h={10} label={t('শিটের সেটের ঘর')} /><Seg now={set} set={setSet} all={BN.slice(0, sets).map((s) => [s, s])} /></Part>}
    {r.doubts.map((d) => <Part key={d.n} title={d.why === 'two' ? t('প্রশ্ন {0}: একাধিক ঘর ভরাট', n(d.n)) : t('প্রশ্ন {0}: দাগ হালকা', n(d.n))}><Crop x={x} at={[answerAt(d.n, 0)[0] - 12, answerAt(d.n, 0)[1] - 4]} w={40} h={8} label={t('প্রশ্ন {0} এর ঘর', n(d.n))} /><Seg now={a[d.n]} set={(v) => setA({ ...a, [d.n]: v })} all={[...LETTERS.map((l, i) => [l as string, BN[i]] as [string, string]), ['', d.why === 'two' ? t('বাতিল') : t('ফাঁকা')]]} /></Part>)}
  </Sheet>
}
const DIG = 45
