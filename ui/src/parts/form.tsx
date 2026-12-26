import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react'
import { small, useFile } from '../lib/files'
import { enrolled, familyOf, find, groupName, groups, phoneOf, recordName, role } from '../lib/me'
import { all, one, records, upload } from '../lib/store'
import type { FieldSpec, Row } from '../lib/types'
import { n, nowIso, plain, t, today, dayName, w } from '../lib/words'
import { Icon } from './icons'
import { Btn, Person, Seg, Sheet } from './ui'

export function Field({ label, hint, need, error, children, wide }: { label: ReactNode; hint?: ReactNode; need?: boolean; error?: string | null; children: ReactNode; wide?: boolean }) {
  return <label className={`field${wide ? ' whole' : ''}${error ? ' wrong' : ''}`}><span>{label}{need && <em aria-label={t('লাগবে')}>*</em>}</span>{children}{error ? <small className="err">{error}</small> : hint && <small>{hint}</small>}</label>
}
type In = Omit<React.InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'> & { value: string | number | null | undefined; set: (s: string) => void }
export const Text = ({ value, set, ...p }: In) => <input type="text" {...p} value={value ?? ''} onChange={(e) => set(e.target.value)} />
/** Digits may be Bangla, Arabic or English; what is kept is a plain number. */
export const Num = ({ value, set, ...p }: In) => <input inputMode="decimal" autoComplete="off" {...p} className={`num ${p.className ?? ''}`} value={value ?? ''} onChange={(e) => set(plain(e.target.value).replace(/[^\d.-]/g, ''))} />
/** Shown as taka, kept as paisa. */
export function Money({ value, set, ...p }: Omit<In, 'set'> & { value: number | null | undefined; set: (x: number | null) => void }) {
  const [text, write] = useState(value === null || value === undefined ? '' : String(value / 100))
  useEffect(() => { if (Math.round(+text * 100) !== (value ?? 0)) write(value === null || value === undefined ? '' : String(value / 100)) }, [value]) // eslint-disable-line react-hooks/exhaustive-deps
  return <span className="money"><i>৳</i><Num {...p} value={text} set={(s) => { write(s); set(s === '' || s === '-' ? null : Math.round(+s * 100)) }} /></span>
}
export const Area = ({ value, set, rows = 3, ...p }: Omit<React.TextareaHTMLAttributes<HTMLTextAreaElement>, 'value' | 'onChange'> & { value: string | null | undefined; set: (s: string) => void }) => <textarea {...p} rows={rows} value={value ?? ''} onChange={(e) => set(e.target.value)} />
export const Select = ({ value, set, all, none, ...p }: { value: string | null | undefined; set: (s: string) => void; all: [string, string][]; none?: string } & Omit<React.SelectHTMLAttributes<HTMLSelectElement>, 'value' | 'onChange'>) => <select {...p} value={value ?? ''} onChange={(e) => set(e.target.value)}>{none !== undefined && <option value="">{none}</option>}{all.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
export const Day = ({ value, set, ...p }: In) => <input type="date" {...p} value={(value as string)?.slice(0, 10) ?? ''} onChange={(e) => set(e.target.value)} />
export const Month = ({ value, set, ...p }: In) => <input type="month" {...p} value={value ?? ''} onChange={(e) => set(e.target.value)} />
export const Time = ({ value, set, ...p }: In) => <input type="time" {...p} value={value ?? ''} onChange={(e) => set(e.target.value)} />
export const Yes = ({ value, set, children }: { value: boolean | null | undefined; set: (x: boolean) => void; children: ReactNode }) => <label className="yes"><input type="checkbox" checked={!!value} onChange={(e) => set(e.target.checked)} /><span>{children}</span></label>
export const Stars = ({ value, set }: { value?: number | null; set?: (x: number) => void }) => <span className="stars" role={set ? 'radiogroup' : 'img'} aria-label={t('{0} তারকা', n(value ?? 0))}>{[1, 2, 3, 4, 5].map((i) => set ? <button type="button" key={i} role="radio" aria-checked={value === i} aria-label={n(i)} className={i <= (value ?? 0) ? 'on' : ''} onClick={() => set(i)}><Icon name="star" /></button> : <i key={i} className={i <= (value ?? 0) ? 'on' : ''}><Icon name="star" size={16} /></i>)}</span>
export const GroupPick = ({ value, set, kinds, none, ...p }: { value?: string | null; set: (s: string) => void; kinds?: string[]; none?: string; 'aria-label'?: string }) => <Select {...p} value={value} set={set} none={none ?? t('{group} বাছুন')} all={groups(kinds).map((g) => [g.uuid, groupName(g)])} />
export const staff = (roles?: string[]) => all('members').filter((m) => m.is_active && (!roles || roles.includes(m.role))).sort((a, b) => a.name.localeCompare(b.name))
export const StaffPick = ({ value, set, roles, none }: { value?: string | null; set: (s: string) => void; roles?: string[]; none?: string }) => <Select value={value} set={set} none={none ?? t('বাছুন')} all={staff(roles).map((m) => [m.uuid, `${m.name} (${role(m.role)})`])} />

/** One student or many, found by a few letters. */
export function StudentPick({ value, set, many, group }: { value: string | string[] | null | undefined; set: (x: any) => void; many?: boolean; group?: string }) { // eslint-disable-line @typescript-eslint/no-explicit-any
  const [open, setOpen] = useState(false), [q, setQ] = useState(''), [only, setOnly] = useState(group ?? '')
  const list = useMemo(() => open ? find(q, all('students').filter((s) => s.state === 'active' && (!only || enrolled(s.uuid).some((x) => x.g.uuid === only)))) : [], [open, q, only])
  const now = many ? ((value as string[]) ?? []) : value ? [value as string] : []
  return <>
    <button type="button" className="picker" onClick={() => setOpen(true)}>{now.length ? <span>{now.slice(0, 3).map((u) => one('students', u)?.name).join(', ')}{now.length > 3 && ` ${t('ও আরও {0} জন', n(now.length - 3))}`}</span> : <span className="hint">{t('{student} বাছুন')}</span>}<Icon name="search" size={20} /></button>
    {open && <Sheet title={t('{student} বাছুন')} close={() => setOpen(false)} foot={many && <><Btn onClick={() => { set([...new Set([...now, ...list.map((s) => s.uuid)])]) }}>{t('দেখা যাচ্ছে এমন সবাই')}</Btn><Btn kind="main" onClick={() => setOpen(false)}>{t('{0} জন বাছা হয়েছে', n(now.length))}</Btn></>}>
      <div className="row"><label className="search"><Icon name="search" size={20} /><input autoFocus type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('নাম, রোল বা মোবাইল')} /></label><GroupPick value={only} set={setOnly} none={t('সব {group}')} /></div>
      <ul className="lines">{list.slice(0, 80).map((s) => { const on = now.includes(s.uuid); return <li key={s.uuid}><button type="button" className={on ? 'on' : ''} onClick={() => { if (many) set(on ? now.filter((x) => x !== s.uuid) : [...now, s.uuid]); else { set(s.uuid); setOpen(false) } }}><Face s={s} /><span><b>{s.name}</b><small>{enrolled(s.uuid).map((x) => `${groupName(x.g)}${x.e.roll ? `, ${t('রোল')} ${n(x.e.roll)}` : ''}`).join(' · ') || n(s.code)}</small></span>{on && <Icon name="check" />}</button></li> })}</ul>
    </Sheet>}
  </>
}
export const Face = ({ s, size = 40 }: { s?: Row | null; size?: number }) => <Person src={useFile(s?.photo ?? s?.data?.photo)} name={s?.name ?? '?'} size={size} />
export function Photo({ id, alt, big }: { id?: string | null; alt?: string; big?: boolean }) { const u = useFile(id); return !id ? null : u ? <a className={`photo${big ? ' big' : ''}`} href={u} target="_blank" rel="noreferrer"><img src={u} alt={alt ?? ''} /></a> : <span className={`photo wait${big ? ' big' : ''}`} /> }

/** A picture from the camera or the phone; a PDF where that makes sense. */
export function FilePick({ value, set, subject, owner, student, pdf, square }: { value?: string | null; set: (id: string | null) => void; subject: string; owner: string; student?: string | null; pdf?: boolean; square?: boolean }) {
  const ref = useRef<HTMLInputElement>(null), [busy, setBusy] = useState(false), [bad, setBad] = useState<string | null>(null), url = useFile(value)
  async function take(f?: File) {
    if (!f) return
    setBusy(true); setBad(null)
    try { set(await upload(f.type.startsWith('image/') ? await small(f, square ? 640 : 1400, square) : f, subject, owner, student)) } catch (e) { setBad(e instanceof Error ? e.message : '') } finally { setBusy(false); if (ref.current) ref.current.value = '' }
  }
  return <span className="filepick">{value && (url ? <img src={url} alt="" onError={(e) => { e.currentTarget.style.display = 'none' }} /> : <Icon name="paper" />)}<Btn icon={value ? 'swap' : 'camera'} busy={busy} onClick={() => ref.current?.click()}>{value ? t('বদলান') : pdf ? t('ছবি বা PDF দিন') : t('ছবি দিন')}</Btn>{value && <Btn icon="trash" kind="quiet" aria-label={t('সরান')} onClick={() => set(null)} />}<input ref={ref} hidden type="file" accept={pdf ? 'image/*,application/pdf' : 'image/*'} onChange={(e) => void take(e.target.files?.[0])} />{bad && <small className="err">{bad}</small>}</span>
}
/** A short voice note. */
export function Voice({ value, set, owner }: { value?: string | null; set: (id: string | null) => void; owner: string }) {
  const rec = useRef<MediaRecorder | null>(null), [on, setOn] = useState(false), [bad, setBad] = useState(''), url = useFile(value)
  async function start() {
    setBad('')
    try {
      const s = await navigator.mediaDevices.getUserMedia({ audio: true }), r = rec.current = new MediaRecorder(s, { audioBitsPerSecond: 24000 }), parts: Blob[] = []
      r.ondataavailable = (e) => parts.push(e.data)
      r.onstop = async () => { s.getTracks().forEach((x) => x.stop()); setOn(false); try { set(await upload(new Blob(parts, { type: r.mimeType.split(';')[0] }), 'voice', owner)) } catch (e) { setBad((e as Error).message) } }
      r.start(); setOn(true); setTimeout(() => r.state === 'recording' && r.stop(), 180000)
    } catch { setBad(t('মাইক্রোফোনের অনুমতি দিন।')) }
  }
  return <span className="filepick">{value && url && <audio controls src={url} />}<Btn icon={on ? 'stop' : 'mic'} kind={on ? 'danger' : 'plain'} onClick={() => on ? rec.current?.stop() : void start()}>{on ? t('থামান') : value ? t('আবার বলুন') : t('ভয়েস নোট')}</Btn>{value && !on && <Btn icon="trash" kind="quiet" aria-label={t('সরান')} onClick={() => set(null)} />}{bad && <small className="err">{bad}</small>}</span>
}
export function Audience({ value, set, due }: { value?: Row | null; set: (x: Row) => void; due?: boolean }) {
  const v = value ?? { type: 'all', ids: [] }
  return <div className="stack"><Seg now={v.type as string} set={(type) => set({ type, ids: [] })} all={[['all', t('সবাই')], ['groups', t('{group}')], ['students', t('বাছা {student}')], ...(due ? [['due', t('বাকি আছে এমন')] as [string, string]] : []), ['staff', t('শুধু স্টাফ')]]} />
    {v.type === 'groups' && <div className="ticks">{groups().map((g) => <Yes key={g.uuid} value={v.ids.includes(g.uuid)} set={(on) => set({ ...v, ids: on ? [...v.ids, g.uuid] : v.ids.filter((x: string) => x !== g.uuid) })}>{groupName(g)}</Yes>)}</div>}
    {v.type === 'students' && <StudentPick many value={v.ids} set={(ids) => set({ ...v, ids })} />}</div>
}
function Rows({ value, set, cols }: { value: Row[] | undefined; set: (x: Row[]) => void; cols: [string, string, string][] }) {
  const rows = value ?? []
  return <div className="rowsin">{rows.map((r, i) => <div key={i}>{cols.map(([k, name, type]) => type === 'money' ? <Money key={k} aria-label={name} placeholder={name} value={r[k]} set={(x) => set(rows.map((o, j) => j === i ? { ...o, [k]: x } : o))} /> : <Text key={k} aria-label={name} placeholder={name} type={type} value={r[k]} set={(x) => set(rows.map((o, j) => j === i ? { ...o, [k]: x } : o))} />)}<Btn icon="cross" kind="quiet" aria-label={t('সরান')} onClick={() => set(rows.filter((_, j) => j !== i))} /></div>)}<Btn small icon="plus" onClick={() => set([...rows, {}])}>{t('আরেকটি')}</Btn></div>
}

/** The input for one field of a register (app/Support/Kinds.php). */
export function Input({ f, value, set, owner, student }: { f: FieldSpec; value: any; set: (x: any) => void; owner: string; student?: string | null }) { // eslint-disable-line @typescript-eslint/no-explicit-any
  if (f.type.startsWith('record.')) return <Select value={value} set={set} none={t('বাছুন')} all={records(f.type.slice(7)).map((r) => [r.uuid, slotName(r)])} />
  switch (f.type) {
    case 'long': return <Area value={value} set={set} />
    case 'math': return <Area value={value} set={set} rows={2} />
    case 'int': case 'num': return <Num value={value} set={set} />
    case 'money': return <Money value={value} set={set} />
    case 'stars': return <Stars value={value} set={set} />
    case 'yes': return <Yes value={value} set={set}>{t('হ্যাঁ')}</Yes>
    case 'date': return <Day value={value} set={set} />
    case 'month': return <Month value={value} set={set} />
    case 'time': return <Time value={value} set={set} />
    case 'datetime': return <Text type="datetime-local" value={value} set={set} />
    case 'phone': return <Text type="tel" inputMode="tel" value={value} set={set} placeholder="01…" />
    case 'link': return <Text type="url" value={value} set={set} placeholder="https://" />
    case 'choice': return f.name === 'weekday' ? <Seg now={value} set={set} all={['6', '0', '1', '2', '3', '4', '5'].map((d) => [d, dayName(+d)])} /> : f.options.length <= 5 ? <Seg now={value} set={(x) => set(x === value && !f.need ? null : x)} all={f.options.map((o) => [o, t(o)])} /> : <Select value={value} set={set} none={t('বাছুন')} all={f.options.map((o) => [o, t(o)])} />
    case 'file': return <FilePick value={value} set={set} subject="record" owner={owner} student={student} pdf />
    case 'student': return <StudentPick value={value} set={set} />
    case 'students': return <StudentPick many value={value} set={set} />
    case 'group': return <GroupPick value={value} set={set} />
    case 'member': return <StaffPick value={value} set={set} />
    case 'members': return <div className="ticks">{staff(['head', 'teacher']).map((m) => <Yes key={m.uuid} value={value?.includes(m.uuid)} set={(on) => set(on ? [...(value ?? []), m.uuid] : value.filter((x: string) => x !== m.uuid))}>{m.name}</Yes>)}</div>
    case 'fund': return <Select value={value ?? 'general'} set={set} all={[['general', t('সাধারণ')], ...records('fund').map((r) => [r.uuid, r.data.name] as [string, string])]} />
    case 'audience': return <Audience value={value} set={set} due />
    case 'stops': return <Rows value={value} set={set} cols={[['name', t('স্টপেজ'), 'text'], ['time', t('সময়'), 'time'], ['fare', t('ভাড়া'), 'money']]} />
    case 'rows': return <Rows value={value} set={set} cols={[['at', t('কবে'), 'date'], ['note', t('কথা'), 'text']]} />
    default: return <Text value={value} set={set} />
  }
}
export const slotName = (r: Row): string => r.kind === 'slot' ? `${groupName(one('groups', r.data.group))}, ${r.data.subject ?? ''} (${dayName(+r.data.weekday)} ${n(r.data.from)})` : recordName(r.uuid) || (r.data.donor ? recordName(r.data.donor) : r.data.phone ?? '')
export const fresh = (fields: FieldSpec[]): Row => Object.fromEntries(fields.flatMap((f): [string, unknown][] => !f.need ? [] : f.type === 'date' ? [[f.name, today()]] : f.type === 'datetime' ? [[f.name, nowIso()]] : f.type === 'fund' ? [[f.name, 'general']] : f.type === 'audience' ? [[f.name, { type: 'all', ids: [] }]] : []))
export const missing = (fields: FieldSpec[], d: Row) => fields.filter((f) => f.need && (d[f.name] === undefined || d[f.name] === null || d[f.name] === '' || d[f.name].length === 0)).map((f) => f.name)
export function Fields({ fields, value, set, owner, bad = [], hide = [] }: { fields: FieldSpec[]; value: Row; set: (d: Row) => void; owner: string; bad?: string[]; hide?: string[] }) {
  return <div className="fields">{fields.filter((f) => !hide.includes(f.name)).map((f) => <div key={f.name} className={`field${['long', 'math', 'audience', 'rows', 'stops', 'members', 'students', 'file'].includes(f.type) ? ' whole' : ''}${bad.includes(f.name) ? ' wrong' : ''}`} role="group" aria-label={t(f.label)}><span>{t(f.label)}{f.need && <em>*</em>}</span><Input f={f} value={value[f.name]} set={(x) => set({ ...value, [f.name]: x === '' ? null : x })} owner={owner} student={value.student} />{bad.includes(f.name) && <small className="err">{t('এটি লাগবে')}</small>}</div>)}</div>
}
export { familyOf, phoneOf, w }
