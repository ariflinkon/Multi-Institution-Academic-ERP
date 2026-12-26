import { createContext, useContext } from 'react'
import { all, by, one, records, useStore } from './store'
import type { Door, Me, Row } from './types'
import { n, plain, t, useLang, w } from './words'

export const MeIt = createContext<{ me: Me; door: Door; reload: () => Promise<void> } | null>(null)
/** Who is here, and the screen is drawn again when rows or words change. */
export function useMe() { useStore(); useLang(); const x = useContext(MeIt)!; const can = (...r: string[]) => r.some((a) => x.me.rights.includes(a)), has = (...m: string[]) => m.some((a) => x.me.modules.includes(a)); return { ...x, i: x.me.institute, set: x.me.institute.settings, can, has, is: (f: string) => x.me.institute.families.includes(f) } }

export const groupName = (g?: Row | null) => g ? [g.name, g.section].filter(Boolean).join(' ') : ''
export const groups = (kinds?: string[]) => all('groups').filter((g) => g.state === 'active' && (!kinds || kinds.includes(g.kind))).sort((a, b) => a.sort - b.sort || a.name.localeCompare(b.name))
export const GROUPS: Record<string, string> = { class: 'শ্রেণি', jamat: 'জামাত', hifz: 'হিফজ দল', batch: 'ব্যাচ', extra: 'অতিরিক্ত ক্লাস' }
export type On = { e: Row; s: Row; g: Row }
/** Who is in a group now, by roll. */
export function inGroup(group: string, states = ['active', 'paused']): On[] {
  const g = one('groups', group)
  return (by('enrolments', 'group').get(group) ?? []).filter((e) => states.includes(e.state)).map((e) => ({ e, s: one('students', e.student)!, g: g! })).filter((x) => x.s && x.g).sort((a, b) => (a.e.roll ?? 9999) - (b.e.roll ?? 9999) || a.s.name.localeCompare(b.s.name))
}
export const enrolled = (student: string, states = ['active', 'paused', 'waiting']): On[] => (by('enrolments', 'student').get(student) ?? []).filter((e) => states.includes(e.state)).map((e) => ({ e, s: one('students', student)!, g: one('groups', e.group)! })).filter((x) => x.g)
export const familyOf = (s?: Row) => one('families', s?.family)
export const phoneOf = (s?: Row): string | null => familyOf(s)?.phone ?? null
export const dueOf = (student: string, until?: string) => (by('charges', 'student').get(student) ?? []).reduce((x, c) => x + (c.due > 0 && (!until || c.due_on.slice(0, 10) <= until) ? c.due : 0), 0)
export const staffName = (id?: string | null) => one('members', id)?.name ?? ''
export const recordName = (id?: string | null) => { const d = one('records', id)?.data; return d ? d.name ?? d.title ?? d.what ?? '' : '' }
export const fundName = (id?: string | null) => !id || id === 'general' ? t('সাধারণ') : recordName(id)
export const ROLES: Record<string, string> = { owner: 'মালিক', head: '{head}', accountant: 'হিসাবরক্ষক', office: 'অফিস', teacher: '{teacher}', warden: 'আবাসিক তত্ত্বাবধায়ক', librarian: 'লাইব্রেরিয়ান', driver: 'চালক', gate: 'গেটের স্টাফ', collector: 'আদায়কারী', guardian: 'অভিভাবক', student: '{student}' }
export const role = (r: string) => t(ROLES[r] ?? r)
/** Finds students by name, roll, number, code or phone, in any digits. */
export function find(text: string, rows = all('students')): Row[] {
  const q = plain(text).toLowerCase().trim()
  if (!q) return rows
  const digits = /^\d+$/.test(q)
  return rows.filter((s) => s.name.toLowerCase().includes(text.trim().toLowerCase()) || s.name_en?.toLowerCase().includes(q) || s.code.toLowerCase().includes(q) || (digits && (q.length > 3 ? phoneOf(s)?.includes(q) : enrolled(s.uuid).some((x) => String(x.e.roll) === q))) || familyOf(s)?.name?.toLowerCase().includes(text.trim().toLowerCase()))
}
export function accounts(me: Me, hand = false): [string, string][] {
  const a: [string, string][] = Object.entries(me.accounts).map(([k, v]) => [k, t(v)])
  for (const b of me.institute.settings.banks ?? []) a.push([`bank:${b.id}`, b.name])
  if (hand) for (const m of all('members')) a.push([`hand:${m.uuid}`, t('{0}-এর হাতে', m.name)])
  return a
}
export const accountName = (me: Me, id: string) => accounts(me, true).find(([k]) => k === id)?.[1] ?? id
export const headName = (me: Me, h: string) => t(me.institute.settings.fee_heads?.[h] ?? ({ advance: 'অগ্রিম' } as Row)[h] ?? h)
export const slotsOn = (weekday: number, who?: string, group?: string) => {
  const list: Row[] = []
  for (const r of records('slot')) if (+r.data.weekday === weekday && (!who || r.data.member === who) && (!group || r.data.group === group)) list.push({ id: r.uuid, group: r.data.group, subject: r.data.subject, from: r.data.from, to: r.data.to, room: r.data.room, member: r.data.member })
  for (const g of groups(['batch', 'extra', 'hifz'])) for (const x of g.times ?? []) if (+x.day === weekday && (!who || (x.teacher ?? g.teacher) === who) && (!group || g.uuid === group)) list.push({ id: `${g.uuid}:${x.day}:${x.from}`, group: g.uuid, subject: '', from: x.from, to: x.to, room: x.room ?? g.room, member: x.teacher ?? g.teacher })
  return list.sort((a, b) => a.from.localeCompare(b.from))
}
/** The groups somebody teaches: as class teacher, by subject or by timetable. */
export const mine = (who: string) => { const ids = new Set<string>(); for (const g of groups()) if (g.teacher === who || g.times?.some((x: Row) => x.teacher === who)) ids.add(g.uuid); for (const s of all('subjects')) if (s.teacher === who && s.is_active) ids.add(s.group); for (const r of records('slot')) if (r.data.member === who) ids.add(r.data.group); return groups().filter((g) => ids.has(g.uuid)) }
export const people = (x: number) => t('{0} জন', n(x))
export const one_ = one
export { w }
