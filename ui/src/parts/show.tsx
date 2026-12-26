import { useMe, fundName, groupName, recordName, staffName } from '../lib/me'
import { one } from '../lib/store'
import type { FieldSpec, Row } from '../lib/types'
import { day, dayName, hour, moment, month, n, num, t, taka } from '../lib/words'
import { Photo, Stars } from './form'
import { Mark } from './ui'

/** A value of a register, written for people. */
export function text(f: FieldSpec, v: any): string { // eslint-disable-line @typescript-eslint/no-explicit-any
  if (v === null || v === undefined || v === '') return ''
  if (f.type.startsWith('record.')) return recordName(v)
  switch (f.type) {
    case 'money': return taka(v)
    case 'int': case 'num': return f.name === 'year' ? n(v) : num(v)
    case 'date': return day(v)
    case 'month': return month(v)
    case 'time': return hour(v)
    case 'datetime': return v.length > 10 ? moment(v) : day(v)
    case 'yes': return v ? t('হ্যাঁ') : t('না')
    case 'student': return one('students', v)?.name ?? ''
    case 'students': return v.length > 3 ? t('{0} জন', n(v.length)) : v.map((x: string) => one('students', x)?.name).join(', ')
    case 'members': return v.map(staffName).join(', ')
    case 'group': return groupName(one('groups', v))
    case 'member': return staffName(v)
    case 'fund': return fundName(v)
    case 'choice': return f.name === 'weekday' ? dayName(+v) : t(v)
    case 'phone': return n(v)
    case 'audience': return { all: t('সবাই'), groups: v.ids?.map((x: string) => groupName(one('groups', x))).join(', '), students: t('{0} জন', n(v.ids?.length)), due: t('বাকি আছে এমন'), staff: t('শুধু স্টাফ') }[v.type as string] ?? ''
    case 'stops': return v.map((s: Row) => s.name).join(', ')
    case 'rows': return v.length ? t('{0} বার', n(v.length)) : ''
    case 'stars': return t('{0} তারকা', n(v))
    case 'file': return v ? t('আছে') : ''
    default: return n(typeof v === 'object' ? '' : String(v))
  }
}
const GOOD = ['yes', 'accepted', 'chosen', 'seen', 'back', 'done', 'in', 'came', 'paid'], BAD = ['no', 'refused', 'lost', 'missed']
export function State({ kind, state }: { kind: string; state: string | null }) { const { me } = useMe(); const name = state && me.registers[kind]?.states?.[state]; return name ? <Mark is={GOOD.includes(state) ? 'good' : BAD.includes(state) ? 'bad' : 'mid'}>{t(name)}</Mark> : null }
/** Everything that is written in a line, one below the other. */
export function Facts({ fields, data }: { fields: FieldSpec[]; data: Row }) {
  return <dl className="facts">{fields.filter((f) => data[f.name] !== undefined && data[f.name] !== null && data[f.name] !== '').map((f) => <div key={f.name}><dt>{t(f.label)}</dt><dd>{f.type === 'file' ? <Photo id={data[f.name]} /> : f.type === 'stars' ? <Stars value={data[f.name]} /> : f.type === 'link' ? <a href={data[f.name]} target="_blank" rel="noopener noreferrer">{data[f.name]}</a> : f.type === 'rows' ? <ul className="plainlist">{data[f.name].map((r: Row, i: number) => <li key={i}>{r.at && (r.at.length > 10 ? moment(r.at.replace(' ', 'T')) : day(r.at))} {r.by && `(${r.by})`} {r.note}</li>)}</ul> : text(f, data[f.name])}</dd></div>)}</dl>
}
