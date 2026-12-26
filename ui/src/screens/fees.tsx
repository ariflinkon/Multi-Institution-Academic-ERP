import { useEffect, useMemo, useState } from 'react'
import { get, ROOT } from '../lib/api'
import { accountName, accounts, dueOf, enrolled, find, fundName, groupName, groups, headName, inGroup, phoneOf, staffName, useMe } from '../lib/me'
import { native, whatsapp } from '../lib/native'
import { receiptLines, receiptPage } from '../lib/papers'
import { png, print, printer, slip } from '../lib/print'
import { go, query } from '../lib/route'
import { act, all, by, nextNumber, one, records, uuid } from '../lib/store'
import type { Me, Row } from '../lib/types'
import { addMonth, between, day, month, n, plain, plus, t, taka, thisMonth, today, w } from '../lib/words'
import { Day, Face, Field, GroupPick, Money, Month, Photo, Select, StudentPick, Text } from '../parts/form'
import { Icon } from '../parts/icons'
import { RecordForm } from '../parts/recordform'
import { Scanner } from '../parts/scan'
import { State } from '../parts/show'
import { Bar, Btn, Empty, LinkBtn, Mark, Page, Part, Search, Seg, Sheet, Table, Tabs, submit, useDo, useOver } from '../parts/ui'
import { Call } from './today'

/** A receipt as papers want it: with the names of the people in it. */
export function forPaper(me: Me, r: Row): [Row, string] {
  const lines = (r.lines ?? []).map((l: Row) => ({ ...l, name: one('students', l.student)?.name })), names = [...new Set(lines.map((l: Row) => l.name).filter(Boolean))] as string[]
  return [{ ...r, lines, goods: r.data?.goods, by: staffName(r.member), account_name: accountName(me, r.account), ...(r.kind === 'donation' ? { fund: fundName(r.data?.fund) } : {}) }, names.join(', ') || r.data?.name || one('students', r.student)?.name || t('ক্রেতা')]
}
/** Everything that can be done with a receipt after it was written. */
export function ReceiptSheet({ id, close, fresh, next }: { id: string; close: () => void; fresh?: boolean; next?: () => void }) {
  const { me, can } = useMe(), r = one('receipts', id), { run, busy } = useDo(), { tell } = useOver()
  if (!r) return null
  const [x, name] = forPaper(me, r), kids: string[] = [...new Set<string>((r.lines ?? []).map((l: Row) => l.student))], due = kids.reduce((q, s) => q + dueOf(s, today()), 0), more = r.kind === 'fee' ? { due } : undefined
  const phone = r.kind === 'donation' ? r.data?.phone ?? one('records', r.donor)?.data.phone : phoneOf(one('students', r.student))
  return <Sheet title={`${r.cancels ? t('বাতিল রসিদ') : r.total < 0 ? t('ফেরতের রসিদ') : t('রসিদ')} ${n(r.no)}`} close={close} foot={next && <Btn kind="main" onClick={next}>{t('পরের জন')}</Btn>}>
    {fresh && <p className="good row"><Icon name="check" /><b>{t('{0} নেওয়া হয়েছে', taka(r.total))}</b></p>}
    <div><p><b>{name}</b></p><p className="mute">{day(r.day)} · {x.account_name}{r.trx && ` · ${r.trx}`} · {x.by}</p></div>
    <ul className="lines">{(x.lines as Row[]).map((l, i) => <li key={i}><div className="line"><span>{kids.length > 1 && `${l.name}: `}{t(l.label)}</span><b>{taka(l.amount)}</b></div></li>)}{(x.goods ?? []).map((g: Row, i: number) => <li key={i}><div className="line"><span>{g.name} × {n(g.qty)}</span><b>{taka(g.qty * g.price)}</b></div></li>)}{x.fund && <li><div className="line"><span>{t('ফান্ড')}: {x.fund}</span></div></li>}<li><div className="line"><span><b>{t('মোট')}</b></span><b>{taka(r.total)}</b></div></li></ul>
    {r.data?.reason && <p className="mute">{t('কারণ')}: {r.data.reason}</p>}{r.cancelled && <Mark is="bad">{t('এই রসিদ বাতিল')}</Mark>}{due > 0 && r.kind === 'fee' && !r.cancelled && <p>{t('এখনো বাকি')}: <b className="bad">{taka(due)}</b></p>}
    <div className="row"><Btn kind={fresh ? 'plain' : 'main'} icon="print" busy={busy} onClick={() => run(() => slip(receiptLines(me, x, name, more), me.letters))}>{t('ছোট স্লিপ')}</Btn><Btn icon="print" busy={busy} onClick={() => run(async () => print(await receiptPage(me, x, name, more), me.letters))}>{t('A4 বা PDF')}</Btn><Btn icon="share" busy={busy} onClick={() => run(async () => native.give(await png(receiptLines(me, x, name, more), me.letters), `receipt-${r.no}.png`))}>{t('ছবি শেয়ার')}</Btn>
      {phone && <Btn icon="message" onClick={() => void whatsapp(phone, `${me.institute.name}\n${t('রসিদ')} ${n(r.no)}\n${name}: ${taka(r.total)}${r.token ? `\n${me.institute.domain ? `https://${me.institute.domain}` : ROOT}/r/${r.token}` : ''}`)}>WhatsApp</Btn>}</div>
    {!printer() && <small>{t('ছোট প্রিন্টার বাছতে সেটিংস > প্রিন্টার দেখুন।')}</small>}
    {!r.cancelled && !r.cancels && r.total > 0 && !r.wait && (can('fees') || r.kind === 'donation') && <Btn kind="quiet" icon="cross" onClick={async () => { const reason = await tell(t('রসিদ মোছা যায় না। কারণ লিখে বাতিল করলে উল্টো রসিদ হবে।'), t('কেন বাতিল'), '', true); if (reason) await run(() => act('receipt.cancel', { uuid: uuid(), receipt: r.uuid, reason }), t('রসিদ বাতিল হয়েছে')) }}>{t('রসিদ বাতিল')}</Btn>}
  </Sheet>
}

export function ReceiptList({ rows }: { rows: Row[] }) {
  const { me } = useMe(), [open, setOpen] = useState<string | null>(null)
  return <><Table rows={rows.slice().sort((a, b) => (b.at ?? b.day).localeCompare(a.at ?? a.day))} on={(r) => setOpen(r.uuid)} empty={<Empty icon="receipt" title={t('এখনো কোনো রসিদ নেই')} />} cols={[{ h: t('রসিদ'), c: (r) => n(r.no) }, { h: t('নাম'), m: 1, c: (r) => <>{forPaper(me, r)[1]} {r.cancelled && <Mark is="bad">{t('বাতিল')}</Mark>}{r.wait && <Mark is="none">{t('পাঠানো বাকি')}</Mark>}</> }, { h: t('তারিখ'), m: 2, c: (r) => `${n(r.no)} · ${day(r.day, false)}` }, { h: t('মাধ্যম'), c: (r) => accountName(me, r.account) }, { h: t('আদায়কারী'), c: (r) => staffName(r.member) }, { h: t('টাকা'), end: true, m: 3, c: (r) => <b className={r.total < 0 ? 'bad' : ''}>{taka(r.total)}</b> }]} />{open && <ReceiptSheet id={open} close={() => setOpen(null)} />}</>
}

/** Name or QR first; everything else about fees behind it. */
export function Fees() {
  const m = useMe(), { can, set, has } = m, q0 = query(), [tab, setTab] = useState(q0.get('tab') ?? 'take'), [q, setQ] = useState(''), [scan, setScan] = useState(!!q0.get('scan')), list = q ? find(q).slice(0, 12) : [], { say } = useOver()
  const claims = records('claim').filter((r) => r.state === 'waiting').length
  const found = (code: string) => { const id = code.replace(/^GXA:/, ''), s = one('students', id) ?? all('students').find((x) => x.code === id); if (s) go(`/collect/${s.uuid}`); else say(t('এই কার্ডটি এখানকার নয়।'), true) }
  const last = all('receipts').filter((r) => r.day.slice(0, 10) === today() && r.kind === 'fee' && r.member === m.me.member.uuid)
  return <Page wide={tab === 'due'} title={t('ফি আদায়')} actions={<><LinkBtn at="/bills" icon="paper">{t('বিল তৈরি')}</LinkBtn><LinkBtn at="/receipts" icon="receipt">{t('সব রসিদ')}</LinkBtn></>}>
    <Tabs now={tab} set={setTab} all={[['take', t('টাকা নিন')], ['due', t('বাকির তালিকা')], ['claims', t('অভিভাবকের জমা'), claims], ['promise', t('পরিশোধের কথা')], ['end', t('দিনশেষ')]]} />
    {tab === 'take' && <><div className="row"><Search value={q} set={setQ} hint={t('কার টাকা নেবেন? নাম, রোল বা মোবাইল')} go={() => list[0] && go(`/collect/${list[0].uuid}`)} /><Btn icon="scan" onClick={() => setScan(!scan)}>{t('QR স্ক্যান')}</Btn></div>
      {scan && <Scanner found={found} />}{set.bank_only && !m.is('coaching') && <div className="warnbox"><Icon name="info" /><span>{t('এই প্রতিষ্ঠানে ফি শুধু ব্যাংক বা অনলাইনে নেওয়া হয়। নগদ টাকা নেওয়া যাবে না।')}</span></div>}
      {q ? <Part><ul className="lines">{list.map((s) => <li key={s.uuid}><button onClick={() => go(`/collect/${s.uuid}`)}><Face s={s} /><span><b>{s.name}</b><small>{enrolled(s.uuid).map((x) => `${groupName(x.g)}${x.e.roll ? `, ${t('রোল')} ${n(x.e.roll)}` : ''}`).join(' · ')}</small></span><b className={dueOf(s.uuid) ? 'bad' : 'good'}>{dueOf(s.uuid) ? taka(dueOf(s.uuid)) : t('বাকি নেই')}</b></button></li>)}{!list.length && <li><p className="mute">{t('"{0}" নামে কাউকে পাওয়া যায়নি', q)}</p></li>}</ul></Part>
        : <Part title={t('আজ আপনি নিয়েছেন {0}', taka(last.reduce((x, r) => x + r.total, 0)))}><ReceiptList rows={last} /></Part>}</>}
    {tab === 'due' && <Dues />}{tab === 'claims' && <Claims />}
    {tab === 'promise' && <Promises />}{tab === 'end' && <DayEnd />}
  </Page>
}

/** Who owes and for how long. For the office only; nothing here can be shown to children or to others. */
function Dues() {
  const { me } = useMe(), [g, setG] = useState(''), [old, setOld] = useState('0'), [some, setSome] = useState(new Set<string>()), { run, busy } = useDo(), [ask, setAsk] = useState<string | null>(null), d = today()
  const rows = useMemo(() => all('students').map((s) => { const open = (by('charges', 'student').get(s.uuid) ?? []).filter((c) => c.due > 0 && c.due_on.slice(0, 10) <= d && (!g || c.group === g)).sort((a, b) => a.due_on.localeCompare(b.due_on)); return { uuid: s.uuid, s, open, due: open.reduce((x, c) => x + c.due, 0), days: open[0] ? between(open[0].due_on.slice(0, 10), d) : 0 } }).filter((r) => r.due > 0 && r.days >= +old).sort((a, b) => b.days - a.days), [g, old, all('charges'), all('students')]) // eslint-disable-line react-hooks/exhaustive-deps
  const total = rows.reduce((x, r) => x + r.due, 0), who = some.size ? rows.filter((r) => some.has(r.uuid)) : rows
  const remind = async (id: string) => { const x = await get(`words/due/${id}`); await act('message.shared', { ids: [], by: 'whatsapp', event: 'due', student: id, body: x.body, to: x.phone }, { quick: true }).catch(() => {}); await whatsapp(x.phone, x.body) }
  return <><div className="row"><GroupPick value={g} set={setG} none={t('সব {group}')} /><Select aria-label={t('কত দিন ধরে')} value={old} set={setOld} all={[['0', t('সব বাকি')], ['30', t('১ মাসের বেশি')], ['60', t('২ মাসের বেশি')], ['90', t('৩ মাসের বেশি')]]} /><span className="grow">{t('{0} জনের বাকি', n(rows.length))} <b className="bad">{taka(total)}</b></span><Btn icon="notice" busy={busy} disabled={!who.length} onClick={() => run((x) => act('notice.send', { uuid: uuid(), data: { title: t('ফি মনে করিয়ে দেওয়া'), body: t('সম্মানিত অভিভাবক, আপনার কিছু ফি বাকি আছে। সুবিধামতো পরিশোধ করলে কৃতজ্ঞ থাকব। কোনো অসুবিধা থাকলে জানাবেন।'), to: { type: 'students', ids: who.map((r) => r.uuid) } }, ...x }), t('{0} জনের অভিভাবকের অ্যাপে গেছে', n(who.length)))}>{t('অ্যাপে তাগাদা')}</Btn></div>
    <small>{t('তাগাদা যায় শুধু অভিভাবকের কাছে। {student}-কে বা অন্য কারও সামনে এই তালিকা দেখাবেন না।')}</small>
    <Table rows={rows} chosen={some} pick={setSome} on={(r) => go(`/collect/${r.uuid}`)} empty={<Empty icon="check" title={t('কারও বাকি নেই')} />} cols={[{ h: t('নাম'), m: 1, c: (r) => r.s.name }, { h: w('group'), m: 2, c: (r) => enrolled(r.uuid).map((x) => groupName(x.g)).join(', ') }, { h: t('কী বাকি'), c: (r) => <small>{r.open.slice(0, 3).map((c) => t(c.label)).join('; ')}{r.open.length > 3 && ` +${n(r.open.length - 3)}`}</small> }, { h: t('কত দিন ধরে'), end: true, c: (r) => <Mark is={r.days > 60 ? 'bad' : r.days > 30 ? 'mid' : 'none'}>{t('{0} দিন', n(r.days))}</Mark> }, { h: t('বাকি'), end: true, m: 3, c: (r) => <b className="bad">{taka(r.due)}</b> }, { h: '', c: (r) => <span className="row" style={{ flexWrap: 'nowrap' }} onClick={(e) => e.stopPropagation()}><Btn small icon="message" aria-label={t('তাগাদা পাঠান')} onClick={() => run(() => remind(r.uuid))} /><Btn small icon="phone" aria-label={t('পরিশোধের কথা')} onClick={() => setAsk(r.uuid)} /></span> }]} />
    {ask && <RecordForm kind="promise" data={{ student: ask }} hide={['student']} close={() => setAsk(null)} title={`${one('students', ask)?.name}: ${t('পরিশোধের কথা')}`} />}</>
}
function Promises() {
  const list = records('promise').slice().sort((a, b) => a.data.on.localeCompare(b.data.on)), d = today(), [add, setAdd] = useState(false)
  return <Part does={<Btn icon="plus" onClick={() => setAdd(true)}>{t('কথা লিখুন')}</Btn>} title={t('কে কবে দেবেন')}>{list.length ? <ul className="lines">{list.map((r) => { const due = dueOf(r.data.student, d), s = one('students', r.data.student); return <li key={r.uuid}><div className="line"><span><b>{s?.name}</b><small>{day(r.data.on)}{r.data.amount && ` · ${taka(r.data.amount)}`}{r.data.parts && ` · ${t('{0} কিস্তিতে', n(r.data.parts))}`}{r.data.note && ` · ${r.data.note}`}</small></span>{due <= 0 ? <Mark is="good">{t('পরিশোধিত')}</Mark> : r.data.on < d ? <Mark is="bad">{t('তারিখ গেছে')}</Mark> : r.data.on === d ? <Mark is="mid">{t('আজ')}</Mark> : null}<Call phone={phoneOf(s)} /></div></li> })}</ul> : <Empty icon="phone" title={t('এখনো কারও সাথে কথা লেখা হয়নি')} />}{add && <RecordForm kind="promise" close={() => setAdd(false)} />}</Part>
}
/** What guardians say they have paid. The office looks into its own account first, then writes the receipt. */
export function Claims() {
  const list = records('claim').slice().sort((a, b) => (a.state === 'waiting' ? 0 : 1) - (b.state === 'waiting' ? 0 : 1) || (b.day ?? '').localeCompare(a.day ?? '')).slice(0, 80), { run, busy } = useDo(), { tell } = useOver()
  return <Part>{list.length ? <ul className="lines">{list.map((r) => <li key={r.uuid}><div className="line" style={{ flexWrap: 'wrap' }}><Photo id={r.data.file} /><span><b>{one('students', r.data.student)?.name}: {taka(r.data.amount)}</b><small>{t(r.data.method)} {r.data.trx} · {day(r.day)}{r.data.note && ` · ${r.data.note}`}</small></span>{r.state === 'waiting' ? <><Btn small kind="main" icon="check" onClick={() => go(`/collect/${r.data.student}?claim=${r.uuid}`)}>{t('মিলেছে, রসিদ দিন')}</Btn><Btn small busy={busy} onClick={async () => { const why = await tell(t('কেন মেলেনি? অভিভাবক এটি দেখবেন।'), t('কারণ')); if (why) await run(() => act('record.save', { uuid: r.uuid, kind: 'claim', state: 'no', data: { ...r.data, answer: why } }), t('সেভ হয়েছে')) }}>{t('মেলেনি')}</Btn></> : <State kind="claim" state={r.state} />}</div></li>)}</ul> : <Empty icon="check" title={t('যাচাই করার মতো কোনো জমা নেই')} />}</Part>
}

/** Student, months, money, receipt. Brothers and sisters are on the same page and on the same receipt. */
export function Collect({ id }: { id?: string }) {
  const m = useMe(), { me, set } = m, s = one('students', id), claim = one('records', query().get('claim')), kids = s ? [s, ...all('students').filter((x) => x.family === s.family && x.uuid !== s.uuid && x.state === 'active')] : [], d = today()
  const bills = useMemo(() => kids.flatMap((k) => (by('charges', 'student').get(k.uuid) ?? []).filter((c) => c.due > 0).sort((a, b) => a.due_on.localeCompare(b.due_on)).map((c) => ({ c, k }))), [id, all('charges')]) // eslint-disable-line react-hooks/exhaustive-deps
  const [amount, setAmount] = useState<Record<string, number>>({}), [ahead, setAhead] = useState<Record<string, number | null>>({}), [account, setAccount] = useState(''), [trx, setTrx] = useState(''), [given, setGiven] = useState<number | null>(null), [done, setDone] = useState<string | null>(null), [more, setMore] = useState(false), { run, busy } = useDo()
  const cash = !(set.bank_only && !m.is('coaching')), ways = accounts(me).filter(([k]) => cash || k !== 'cash'), pay = account || (claim ? { 'বিকাশ': 'bkash', 'নগদ অ্যাপ': 'nagad', 'রকেট': 'rocket' }[claim.data.method as string] ?? ways.find(([k]) => k.startsWith('bank:'))?.[0] : null) || ways[0]?.[0] || ''
  // What is due by now is ticked already.
  useEffect(() => { const first = bills.filter((b) => b.k.uuid === id && b.c.due_on.slice(0, 10) <= plus(d, 31)); let left = claim ? claim.data.amount : Infinity; setAmount(Object.fromEntries(first.map((b) => { const x = Math.min(left, b.c.due); left -= x; return [b.c.uuid, x] }).filter(([, x]) => (x as number) > 0))); if (claim && left > 0 && left < Infinity) setAhead({ [id!]: left }); if (claim) setTrx(claim.data.trx ?? '') }, [id]) // eslint-disable-line react-hooks/exhaustive-deps
  if (!s) return <Page title={t('ফি আদায়')} up="/fees"><Empty icon="people" title={t('{student} পাওয়া যায়নি')} /></Page>
  const lines = bills.filter((b) => amount[b.c.uuid] > 0).map((b) => ({ charge: b.c.uuid, amount: amount[b.c.uuid] })), first = Object.entries(ahead).filter(([, x]) => x).map(([student, x]) => ({ student, amount: x! })), total = [...lines, ...first].reduce((x, l) => x + l.amount, 0)
  const monthly = enrolled(s.uuid).flatMap((x) => (x.g.fees ?? []).filter((f: Row) => f.every === 'month').map((f: Row) => x.e.fee?.amounts?.[f.head] ?? f.amount)).reduce((a: number, b: number) => a + b, 0)
  async function take() { const id = uuid(); const r = await run(() => act('receipt.take', { uuid: id, no: nextNumber(), account: pay, trx: trx || null, claim: claim?.uuid ?? null, lines, ahead: first })); if (r) { setDone(id); setAmount({}); setAhead({}); setGiven(null); setTrx('') } }
  return <Page title={s.name} up="/fees" sub={enrolled(s.uuid).map((x) => `${groupName(x.g)}${x.e.roll ? `, ${t('রোল')} ${n(x.e.roll)}` : ''}`).join(' · ')} actions={<LinkBtn at={`/student/${s.uuid}?tab=fees`} icon="person">{t('সব হিসাব')}</LinkBtn>}>
    {kids.map((k) => { const own = bills.filter((b) => b.k.uuid === k.uuid), far = own.filter((b) => b.c.due_on.slice(0, 10) > plus(d, 31)), near = own.filter((b) => !far.includes(b)); return (own.length > 0 || k.uuid === s.uuid) && <Part key={k.uuid} title={kids.length > 1 ? k.name : t('কোন মাস বা খাতের টাকা')} does={own.length > 0 && <Btn small onClick={() => setAmount({ ...amount, ...Object.fromEntries(near.map((b) => [b.c.uuid, near.every((x) => amount[x.c.uuid]) ? 0 : b.c.due])) })}>{near.every((b) => amount[b.c.uuid]) ? t('সব তুলে দিন') : t('সব বাছুন')}</Btn>}>
      {k.ahead > 0 && <p className="good">{t('অগ্রিম জমা আছে {0}', taka(k.ahead))}</p>}
      {own.length ? <ul className="lines">{[...near, ...(more ? far : [])].map(({ c }) => <li key={c.uuid}><div className="line"><label className="yes grow"><input type="checkbox" checked={!!amount[c.uuid]} onChange={(e) => setAmount({ ...amount, [c.uuid]: e.target.checked ? c.due : 0 })} /><span><b>{t(c.label)}</b><small>{c.due_on.slice(0, 10) < d ? <span className="bad">{t('বাকি')} · {day(c.due_on, false)}</span> : day(c.due_on, false)}{c.due < c.amount - c.discount && ` · ${t('আংশিক দেওয়া')}`}</small></span></label>{amount[c.uuid] ? <span style={{ width: 128 }}><Money aria-label={t(c.label)} value={amount[c.uuid]} set={(x) => setAmount({ ...amount, [c.uuid]: Math.min(x ?? 0, c.due) })} /></span> : <b>{taka(c.due)}</b>}</div></li>)}{far.length > 0 && !more && <li><Btn kind="quiet" onClick={() => setMore(true)}>{t('সামনের আরও {0}টি বিল', n(far.length))}</Btn></li>}</ul> : <p className="good">{t('কোনো বাকি নেই।')}</p>}
      {ahead[k.uuid] === undefined ? <Btn kind="quiet" small icon="plus" onClick={() => setAhead({ ...ahead, [k.uuid]: k.uuid === s.uuid && monthly ? monthly : null })}>{t('অগ্রিম নিন')}</Btn> : <Field label={t('অগ্রিম')} hint={t('পরের বিল হলে নিজে থেকে কেটে যাবে')}><Money value={ahead[k.uuid]} set={(x) => setAhead({ ...ahead, [k.uuid]: x })} /></Field>}</Part> })}
    <Part title={t('কীভাবে দিলেন')}><Seg now={pay} set={setAccount} all={ways} />{pay !== 'cash' && <Field label={t('TrxID বা স্লিপ নম্বর')}><Text value={trx} set={setTrx} /></Field>}{pay === 'cash' && total > 0 && <Field label={t('হাতে কত দিলেন (ফেরত হিসাব করতে)')}><Money value={given} set={setGiven} /></Field>}{pay === 'cash' && given !== null && given > total && <p>{t('ফেরত দিন')} <b className="big">{taka(given - total)}</b></p>}</Part>
    <div className="stick"><span className="grow">{t('মোট')} <b className="big">{taka(total)}</b></span><Btn kind="main" icon="receipt" busy={busy} disabled={!total || !pay} onClick={take}>{t('টাকা নিলাম, রসিদ দিন')}</Btn></div>
    {done && <ReceiptSheet id={done} fresh close={() => setDone(null)} next={() => go('/fees')} />}
  </Page>
}

/** Bills of a month for all groups, in small portions, so a big institute is no trouble for the server. */
export function Bills() {
  const m = useMe(), [mo, setMo] = useState(thisMonth()), [at, setAt] = useState<number | null>(null), [r, setR] = useState<{ made: number; there: number; bad: string[] } | null>(null), [x, set] = useState<Row>({ head: 'exam', due_on: plus(today(), 7), on: 'group' }), { run, busy } = useDo(), { ask } = useOver()
  const list = groups().filter((g) => inGroup(g.uuid).length), done = (g: string) => all('charges').filter((c) => c.group === g && c.period === mo).length
  async function month1() {
    if (!await ask(t('{0} মাসের বিল তৈরি হবে। আগে তৈরি হওয়া বিল বদলাবে না, একই মাস দুবারও হবে না।', month(mo)))) return
    const sum = { made: 0, there: 0, bad: [] as string[] }; setR(null)
    for (const [i, g] of list.entries()) { setAt(i); try { const y = await act('fee.run', { month: mo, group: g.uuid }); sum.made += y.made; sum.there += y.there } catch (e) { sum.bad.push(`${groupName(g)}: ${(e as Error).message}`) } }
    setAt(null); setR(sum)
  }
  async function one1() { if (await run((y) => act('fee.charge', { uuid: uuid(), head: x.head, label: x.label || headName(m.me, x.head), amount: x.amount, due_on: x.due_on, ...(x.on === 'group' ? { group: x.group } : { students: x.students ?? [] }), ...y }), (y) => t('{0} জনের বিল হয়েছে', n(y.made)))) set({ ...x, label: '', amount: null, students: [] }) }
  return <Page title={t('বিল তৈরি')} up="/fees"><Part title={t('মাসের বিল একসাথে')}><Field label={t('মাস')}><Month value={mo} set={(v) => v && setMo(v)} max={addMonth(thisMonth(), 12)} /></Field>
    <ul className="lines">{list.map((g, i) => <li key={g.uuid}><div className="line"><span>{groupName(g)}<small>{t('{0} জন', n(inGroup(g.uuid).length))}</small></span>{at !== null && at === i ? <i className="spin" /> : done(g.uuid) ? <Mark is="good">{t('{0}টি বিল আছে', n(done(g.uuid)))}</Mark> : <Mark is="none">{t('হয়নি')}</Mark>}</div></li>)}</ul>
    {at !== null && <><Bar part={at} of={list.length} is="main" /><p role="status">{t('{0}টির মধ্যে {1}টি শেষ', n(list.length), n(at))}</p></>}{r && <div className={`warnbox${r.bad.length ? ' bad' : ''}`}><Icon name={r.bad.length ? 'warn' : 'check'} /><span>{t('নতুন বিল {0}টি। আগে থেকে ছিল {1}টি।', n(r.made), n(r.there))}{r.bad.map((b) => <span key={b}><br />{b}</span>)}</span></div>}<Btn kind="main" busy={at !== null} disabled={!list.length} onClick={month1}>{t('{0} মাসের বিল তৈরি করুন', month(mo))}</Btn></Part>
    <Part title={t('আলাদা একটি বিল')}><form className="stack" onSubmit={submit(() => void one1())}><Seg now={x.on} set={(on) => set({ ...x, on })} all={[['group', t('পুরো {group}')], ['students', t('বাছা {student}')]]} />{x.on === 'group' ? <GroupPick value={x.group} set={(group) => set({ ...x, group })} /> : <StudentPick many value={x.students} set={(students) => set({ ...x, students })} />}<div className="fields"><Field label={t('খাত')}><Select value={x.head} set={(head) => set({ ...x, head })} all={Object.keys(m.set.fee_heads ?? {}).map((k) => [k, headName(m.me, k)])} /></Field><Field label={t('কী বাবদ')}><Text value={x.label} set={(label) => set({ ...x, label })} placeholder={headName(m.me, x.head)} /></Field><Field label={t('টাকা')} need><Money required value={x.amount} set={(amount) => set({ ...x, amount })} /></Field><Field label={t('শেষ তারিখ')}><Day value={x.due_on} set={(due_on) => set({ ...x, due_on })} /></Field></div><Btn type="submit" kind="main" busy={busy} disabled={!x.amount || (x.on === 'group' ? !x.group : !x.students?.length)}>{t('বিল দিন')}</Btn></form></Part></Page>
}
export function Receipts() {
  const [q, setQ] = useState(''), [d, setDay] = useState(''), [who, setWho] = useState(''), { me, can } = useMe(), p = plain(q).toUpperCase(), staff = [...new Set(all('receipts').map((r) => r.member).filter(Boolean))]
  const rows = all('receipts').filter((r) => (!d || r.day.slice(0, 10) === d) && (!who || r.member === who) && (!q || r.no.includes(p) || forPaper(me, r)[1].toLowerCase().includes(q.toLowerCase()) || r.trx?.toUpperCase().includes(p)))
  return <Page wide title={t('রসিদ')} up="/fees" sub={t('শেষ ৪ মাস। আগেরগুলো রিপোর্টে।')}><div className="row"><Search value={q} set={setQ} hint={t('রসিদ নম্বর, নাম বা TrxID')} /><Day aria-label={t('তারিখ')} value={d} set={setDay} style={{ width: 'auto' }} />{can('fees', 'money') && <Select aria-label={t('আদায়কারী')} value={who} set={setWho} none={t('সবাই')} all={staff.map((x) => [x, staffName(x)])} />}<b>{taka(rows.reduce((x, r) => x + r.total, 0))}</b></div><ReceiptList rows={rows} /></Page>
}
/** What each collector took today, and handing the cash over to somebody who confirms it. */
export function DayEnd() {
  const { me, can } = useMe(), [d, setDay] = useState(today()), rows = all('receipts').filter((r) => r.day.slice(0, 10) === d), who = [...new Set(rows.map((r) => r.member))], { run, busy } = useDo(), { ask } = useOver()
  const hand = (m: string) => all('entries').filter((e) => e.account === `hand:${m}`).reduce((x, e) => x + e.amount, 0)
  return <><div className="row"><Day aria-label={t('তারিখ')} value={d} max={today()} set={(x) => x && setDay(x)} style={{ width: 'auto' }} /></div>{who.length ? who.map((m) => { const own = rows.filter((r) => r.member === m), ways = [...new Set(own.map((r) => r.account))], inHand = hand(m); return <Part key={m} title={staffName(m) || t('অনলাইন')}><ul className="lines">{ways.map((a) => <li key={a}><div className="line"><span>{accountName(me, a)}<small>{t('{0}টি রসিদ', n(own.filter((r) => r.account === a).length))}</small></span><b>{taka(own.filter((r) => r.account === a).reduce((x, r) => x + r.total, 0))}</b></div></li>)}<li><div className="line"><span><b>{t('মোট')}</b></span><b>{taka(own.reduce((x, r) => x + r.total, 0))}</b></div></li></ul>{inHand > 0 && <div className="row"><span className="grow">{t('হাতে আছে')} <b>{taka(inHand)}</b></span>{can('money') ? <Btn kind="main" busy={busy} onClick={async () => { if (await ask(t('{0}-এর কাছ থেকে {1} বুঝে নিয়েছেন?', staffName(m), taka(inHand)))) await run(() => act('money.move', { uuid: uuid(), from: `hand:${m}`, to: 'cash', amount: inHand, note: t('দিনশেষের হিসাব') }), t('টাকা বুঝে নেওয়া হয়েছে')) }}>{t('টাকা বুঝে নিলাম')}</Btn> : <small>{t('টাকা যিনি বুঝে নেবেন তিনি নিশ্চিত করবেন।')}</small>}</div>}</Part> }) : <Empty icon="taka" title={t('এই দিন কোনো টাকা নেওয়া হয়নি')} />}</>
}
