/* What an act changes on this device before the server has it. The server works everything out again; this only keeps the screens honest meanwhile. */
import type { Act, Row } from './types'

export type View = { get: (table: string, id: string) => Row | undefined; all: (table: string) => Row[]; put: (table: string, r: Row) => void }

export function over(a: Act, v: View, me: string) {
  const d = a.data, day = a.at.slice(0, 10)
  switch (a.type) {
    case 'sheet.mark': {
      const old = v.all('sheets').find((s) => s.group === d.group && s.day.slice(0, 10) === d.day && (s.slot ?? '') === (d.slot ?? ''))
      const marks = { ...old?.marks }
      const t = Math.floor(Date.parse(a.at) / 1000)
      for (const [e, m] of Object.entries(d.marks as Record<string, Row>)) if ((marks[e]?.[3] ?? 0) <= t) marks[e] = [m[0], m[1] ?? null, m[2] ?? marks[e]?.[2] ?? null, t]
      v.put('sheets', { uuid: old?.uuid ?? d.uuid, group: d.group, day: d.day, slot: d.slot ?? '', marks, wait: true })
      break
    }
    case 'receipt.take': {
      const lines: Row[] = []
      for (const l of d.lines) {
        const c = v.get('charges', l.charge)
        if (!c) continue
        v.put('charges', { ...c, due: Math.max(0, c.due - l.amount) })
        lines.push({ label: c.label, amount: l.amount, student: c.student })
      }
      for (const l of d.ahead ?? []) lines.push({ label: 'অগ্রিম', amount: l.amount, student: l.student })
      const s = v.get('students', lines[0]?.student)
      v.put('receipts', { uuid: d.uuid, no: d.no, kind: 'fee', family: s?.family, student: s?.uuid, total: lines.reduce((x, l) => x + l.amount, 0), account: d.account, trx: d.trx, day, at: a.at, member: me, lines, wait: true })
      break
    }
    case 'donation.take': {
      const donor = d.donor ? v.get('records', d.donor)?.data : null
      v.put('receipts', { uuid: d.uuid, no: d.no, kind: 'donation', total: d.amount, account: d.account, day, at: a.at, member: me, lines: [], data: { name: donor?.name ?? d.name, fund: d.fund, from: d.from }, wait: true })
      break
    }
    case 'entry.voucher':
      v.put('entries', { uuid: d.uuid, day: d.day ?? day, account: d.account, fund: d.fund ?? 'general', head: d.head, kind: d.side === 'out' ? 'spend' : 'income', amount: d.side === 'out' ? -d.amount : d.amount, member: me, note: d.note, data: { to: d.to, file: d.file }, wait: true })
      break
    case 'paper.marks': {
      const p = v.get('papers', d.paper)
      if (!p) break
      const marks = { ...p.marks }
      for (const [e, m] of Object.entries(d.marks as Record<string, Row>)) {
        const parts = { ...marks[e]?.parts }
        for (const [k, x] of Object.entries(m.parts ?? {})) if (x === null || x === '') delete parts[k]; else parts[k] = x
        marks[e] = { ...marks[e], ...m, parts }
      }
      v.put('papers', { ...p, marks })
      break
    }
    case 'recite.save':
      for (const l of d.lines) v.put('recites', { uuid: l.uuid, student: l.student, member: me, day: d.day, kind: l.gone ? 'gone' : l.kind, para: l.para, mistakes: l.mistakes ?? 0, stuck: l.stuck ?? 0, tajweed: l.tajweed ?? 0, quality: l.quality, data: { from: l.from, to: l.to, sura: l.sura, ayah: l.ayah, note: l.note }, wait: true })
      break
    case 'lesson.save': v.put('lessons', { ...v.get('lessons', d.uuid), ...d, member: d.member ?? me, wait: true }); break
    case 'staff.day': { const o = v.all('staff_days').find((x) => x.member === d.member && x.day.slice(0, 10) === d.day); v.put('staff_days', { ...o, ...d, uuid: o?.uuid ?? a.uuid }); break }
    case 'meal.mark':
      for (const [s, m] of Object.entries(d.marks as Record<string, Row>)) { const o = v.all('meals').find((x) => x.student === s && x.day.slice(0, 10) === d.day); v.put('meals', { uuid: o?.uuid ?? `${s}:${d.day}`, student: s, day: d.day, marks: { ...o?.marks, ...m } }) }
      break
    case 'record.save': {
      const o = v.get('records', d.uuid)
      v.put('records', { is_active: true, member: me, ...o, uuid: d.uuid, kind: d.kind, state: d.state ?? o?.state ?? null, student: d.data.student ?? o?.student, group: d.data.group ?? o?.group, day: d.data.day ?? d.data.from ?? o?.day ?? day, data: { ...o?.data, ...d.data }, wait: true })
      break
    }
  }
}
