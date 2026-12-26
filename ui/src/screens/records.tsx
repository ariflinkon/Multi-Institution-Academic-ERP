import { useState, type ReactNode } from 'react'
import { useMe } from '../lib/me'
import { act, one, records } from '../lib/store'
import type { FieldSpec, Row } from '../lib/types'
import { day, n, t } from '../lib/words'
import { Photo } from '../parts/form'
import { RecordForm } from '../parts/recordform'
import { Facts, State, text } from '../parts/show'
import { Btn, Empty, Page, Search, Seg, Sheet, Table, useDo, useOver, type Col } from '../parts/ui'

const LONG = ['long', 'file', 'rows', 'stops', 'yes', 'math']
/** What a line of a register says about itself in one glance. */
const lead = (f: FieldSpec[]) => f.find((x) => x.name === 'student') ?? f.find((x) => x.name === 'member') ?? f[0]
/** One register: a list to look through, the details at the side, and what may be done with a line. */
export function Register({ kind, rows, data, hide = [], does, add = true, note, empty, title }: { kind: string; rows?: Row[]; data?: Row; hide?: string[]; does?: (r: Row, close: () => void) => ReactNode; add?: boolean; note?: ReactNode; empty?: string; title?: string }) {
  const { me } = useMe(), reg = me.registers[kind], [q, setQ] = useState(''), [state, setState] = useState(''), [open, setOpen] = useState<string | null>(null), [form, setForm] = useState<Row | 'new' | null>(null)
  if (!reg) return <Empty title={t('এই অংশটি আপনার জন্য চালু নেই')} />
  const fields = reg.fields as FieldSpec[], main = lead(fields), others = fields.filter((f) => f !== main && !LONG.includes(f.type) && !hide.includes(f.name)).slice(0, 5), all = (rows ?? records(kind)).filter((r) => (!state || r.state === state) && (!q || fields.some((f) => text(f, r.data[f.name]).toLowerCase().includes(q.toLowerCase())))).sort((a, b) => (b.day ?? '').localeCompare(a.day ?? '') || (b.rev ?? 1e15) - (a.rev ?? 1e15)), now = one('records', open)
  const cols: Col<Row>[] = [{ h: t(main.label), m: 1, c: (r) => <b>{text(main, r.data[main.name])}</b> }, ...others.map((f, i): Col<Row> => ({ h: t(f.label), m: i < 1 ? 2 : undefined, end: ['money', 'int', 'num'].includes(f.type), c: (r) => text(f, r.data[f.name]) })), ...(reg.states ? [{ h: t('অবস্থা'), m: 3, c: (r) => <State kind={kind} state={r.state} /> } as Col<Row>] : [])]
  return <section className="part plain">
    <header>{title && <h2>{title}</h2>}<div className="row">{(rows ?? records(kind)).length > 7 && <Search value={q} set={setQ} hint={t('খুঁজুন')} />}{reg.states && <Seg now={state} set={setState} all={[['', t('সব')], ...Object.entries(reg.states).map(([k, v]) => [k, t(v as string)] as [string, string])]} />}{reg.write && add && <Btn kind="main" icon="plus" onClick={() => setForm('new')}>{t('নতুন লিখুন')}</Btn>}</div></header>
    {note}
    <Table rows={all} cols={cols} on={(r) => setOpen(r.uuid)} now={open} empty={<Empty title={empty ?? t('এখানে এখনো কিছু লেখা হয়নি')} />} />
    {now && <Detail kind={kind} r={now} close={() => setOpen(null)} edit={() => { setForm(now); setOpen(null) }} does={does} />}
    {form && <RecordForm kind={kind} row={form === 'new' ? undefined : form} data={form === 'new' ? data : undefined} hide={hide} close={() => setForm(null)} />}
  </section>
}
export function Detail({ kind, r, close, edit, does }: { kind: string; r: Row; close: () => void; edit?: () => void; does?: (r: Row, close: () => void) => ReactNode }) {
  const { me } = useMe(), reg = me.registers[kind], { run, busy } = useDo(), { ask } = useOver(), fields = reg.fields as FieldSpec[], pic = fields.find((f) => f.type === 'file'), step = (state: string) => run((x) => act('record.save', { uuid: r.uuid, kind, data: r.data, state, ...x }), t('সেভ হয়েছে'))
  return <Sheet title={text(lead(fields), r.data[lead(fields).name]) || t(reg.name)} close={close} foot={reg.write && <>{edit && <Btn icon="edit" onClick={edit}>{t('বদলান')}</Btn>}<Btn icon="trash" kind="quiet" busy={busy} onClick={async () => { if (await ask(t('এটি তালিকা থেকে সরাবেন?'), t('সরান'), true) && await run(() => act('record.gone', { record: r.uuid }), t('সরানো হয়েছে'))) close() }}>{t('সরান')}</Btn></>}>
    <p className="mute">{t(reg.name)}{r.day && ` · ${day(r.day)}`} <State kind={kind} state={r.state} /></p>
    {does?.(r, close)}
    {reg.write && reg.states && <div className="row">{Object.entries(reg.states).filter(([k]) => k !== r.state).map(([k, v]) => <Btn key={k} small busy={busy} onClick={() => step(k)}>{t(v as string)}</Btn>)}</div>}
    {pic && r.data[pic.name] && <Photo big id={r.data[pic.name]} />}<Facts fields={fields.filter((f) => f !== pic)} data={r.data} />{r.data.yes_by && <p>{t('{0} অ্যাপ থেকে অনুমতি দিয়েছেন', r.data.yes_by)}, {n(r.data.yes_at)}</p>}</Sheet>
}
export function Records({ id = '' }: { id?: string }) {
  const { me } = useMe(), reg = me.registers[id]
  return <Page wide title={reg ? t(reg.name) : t('পাতাটি নেই')} up="/more"><Register kind={id} /></Page>
}
