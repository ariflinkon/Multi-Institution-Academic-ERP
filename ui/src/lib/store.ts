/*
 * The copy on this device. Rows of the server lie encrypted in IndexedDB, a bucket at a time; what was written without internet waits in a queue and is
 * laid over the rows until the server has it. Guardians and students have one bundle instead of rows.
 */
import { SecureStorage } from '@aparajita/capacitor-secure-storage'
import { openDB, type IDBPDatabase } from 'idb'
import { useSyncExternalStore } from 'react'
import { APP, get, post, Refused, Silent, useKey } from './api'
import { over, type View } from './over'
import type { Act, Me, Row } from './types'
import { nowIso } from './words'

export const uuid = () => crypto.randomUUID()
let db: IDBPDatabase | null = null
let lock: CryptoKey | null = null
let base = new Map<string, Map<string, Row>>()
let laid = new Map<string, Map<string, Row>>()
let queue: Act[] = []
let rev = 0, scope = ''
let family: Row | null = null
export const net = { on: navigator.onLine, busy: false, first: false, at: null as string | null }

// ------------------------------------------------------------------ news for the screens
const heard = new Set<() => void>()
let turn = 0
const kept = new Map<string, Row[]>()
export const ring = () => { turn++; kept.clear(); heard.forEach((f) => f()) }
export const useStore = () => useSyncExternalStore((f) => { heard.add(f); return () => { heard.delete(f) } }, () => turn)

// ------------------------------------------------------------------ locked storage
const enc = new TextEncoder(), dec = new TextDecoder()
async function seal(x: unknown) { const iv = crypto.getRandomValues(new Uint8Array(12)); return { iv, d: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, lock!, enc.encode(JSON.stringify(x))) } }
async function open<T>(b?: { iv: Uint8Array<ArrayBuffer>; d: ArrayBuffer }): Promise<T | null> { if (!b) return null; try { return JSON.parse(dec.decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: b.iv }, lock!, b.d))) } catch { return null } }

/** In a browser the key cannot be read out by anybody; in the phone app it lies in the safe of the system. */
async function theKey(): Promise<CryptoKey> {
  if (APP) {
    let k = await SecureStorage.getItem('data')
    if (!k) { k = btoa(String.fromCharCode(...crypto.getRandomValues(new Uint8Array(32)))); await SecureStorage.setItem('data', k) }
    return crypto.subtle.importKey('raw', Uint8Array.from(atob(k), (c) => c.charCodeAt(0)), 'AES-GCM', false, ['encrypt', 'decrypt'])
  }
  const old = await db!.get('keep', 'key') as CryptoKey | undefined
  if (old) return old
  const fresh = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt'])
  await db!.put('keep', fresh, 'key')
  return fresh
}

export async function start() {
  db = await openDB('academy', 1, { upgrade: (d) => { d.createObjectStore('keep'); d.createObjectStore('rows'); d.createObjectStore('queue'); d.createObjectStore('files') } })
  lock = await theKey()
  if (APP) useKey(await SecureStorage.getItem('login'))
}
export const keep = async (name: string, x: unknown) => { await db!.put('keep', await seal(x), name) }
export const kept_ = async <T,>(name: string): Promise<T | null> => open<T>(await db!.get('keep', name))
export const keepLogin = async (k: string | null) => { useKey(k); if (APP) await (k ? SecureStorage.setItem('login', k) : SecureStorage.removeItem('login')) }

/** Which bucket a row lies in: one change writes a small part only. */
const bucket = (table: string, id: string) => `${table}:${id[0]}`
async function write(changed: Set<string>) {
  for (const name of changed) {
    const [table, c] = name.split(':')
    const some = [...(base.get(table)?.values() ?? [])].filter((r) => r.uuid[0] === c)
    await db!.put('rows', await seal(some), name)
  }
  await keep('mark', { rev, scope, at: net.at })
}

export async function load(me: Me) {
  const mark = await kept_<{ rev: number; scope: string; at: string }>('mark')
  const whose = await kept_<string>('whose')
  const mine = `${me.institute.uuid}:${me.member.uuid}`
  if (whose !== mine) { await wipe(true); await keep('whose', mine) }
  else {
    rev = mark?.rev ?? 0; scope = mark?.scope ?? ''; net.at = mark?.at ?? null
    base = new Map()
    for (const name of await db!.getAllKeys('rows')) for (const r of (await open<Row[]>(await db!.get('rows', name))) ?? []) put(String(name).split(':')[0], r)
    family = await kept_<Row>('family')
  }
  queue = []
  for (const k of await db!.getAllKeys('queue')) { const a = await open<Act>(await db!.get('queue', k)); if (a) queue.push(a) }
  queue.sort((a, b) => a.at.localeCompare(b.at))
  number = Math.max(me.receipts, (await kept_<number>(`receipts:${me.member.uuid}:${me.prefix}`)) ?? 0)
  prefix = me.prefix; person = me.member.uuid
  lay()
}
const put = (table: string, r: Row) => { let m = base.get(table); if (!m) base.set(table, m = new Map()); m.set(r.uuid, r) }

/** Everything of this person goes: another one signs in, or the phone was put out from the office. What still waits is kept only for the same person. */
export async function wipe(all = false) {
  base = new Map(); laid = new Map(); family = null; rev = 0; scope = ''; net.at = null
  await db!.clear('rows'); await db!.delete('keep', 'mark'); await db!.delete('keep', 'family')
  if (all) { queue = []; await db!.clear('queue'); await db!.clear('files'); await db!.delete('keep', 'whose'); await db!.delete('keep', 'me') }
  ring()
}

// ------------------------------------------------------------------ reading
const view: View = {
  get: (table, id) => laid.get(table)?.get(id) ?? base.get(table)?.get(id),
  all: (table) => { const top = laid.get(table), low = base.get(table); return top ? [...[...(low?.values() ?? [])].map((r) => top.get(r.uuid) ?? r), ...[...top.values()].filter((r) => !low?.has(r.uuid))] : [...(low?.values() ?? [])] },
  put: (table, r) => { let m = laid.get(table); if (!m) laid.set(table, m = new Map()); m.set(r.uuid, r) },
}
export const one = (table: string, id?: string | null): Row | undefined => id ? view.get(table, id) : undefined
export function all(table: string): Row[] { let x = kept.get(table); if (!x) kept.set(table, x = view.all(table)); return x }
export function records(kind: string, gone = false): Row[] { const k = `records/${kind}/${gone}`; let x = kept.get(k); if (!x) kept.set(k, x = all('records').filter((r) => r.kind === kind && (gone || r.is_active))); return x }
/** Rows by the uuid of what they belong to. */
const maps = new Map<string, { turn: number; m: Map<string, Row[]> }>()
export function by(table: string, field: string): Map<string, Row[]> {
  const k = `${table}.${field}`, old = maps.get(k)
  if (old?.turn === turn) return old.m
  const m = new Map<string, Row[]>()
  for (const r of all(table)) { const v = r[field]; if (v) { const l = m.get(v); l ? l.push(r) : m.set(v, [r]) } }
  maps.set(k, { turn, m })
  return m
}
export const waiting = () => queue
export const home = () => family
const lay = () => { laid = new Map(); for (const a of queue) try { over(a, view, person) } catch { /* the server decides */ } ring() }

// ------------------------------------------------------------------ writing
/** What can be written without internet. Everything else needs the answer of the server at once. */
const OFFLINE = new Set(['sheet.mark', 'sheet.scan', 'receipt.take', 'paper.marks', 'omr.save', 'recite.save', 'donation.take', 'entry.voucher', 'lesson.save', 'meal.mark', 'staff.day', 'sale.make', 'pocket.write', 'record.save', 'attempt.answer', 'home.record', 'home.seen', 'message.shared'])
let number = 0, prefix: string | null = null, person = ''
export const nextNumber = () => prefix ? `${prefix}-${number + 1}` : null
const count = async (no?: string | null) => { const m = no?.match(/^([A-Z]+)-(\d+)$/); if (m && m[1] === prefix && +m[2] > number) { number = +m[2]; await keep(`receipts:${person}:${prefix}`, number) } }

async function wait(a: Act) {
  a.offline = true
  if ('no' in a.data && prefix) { a.data.no = nextNumber(); await count(a.data.no as string) }
  queue.push(a)
  await db!.put('queue', await seal(a), a.uuid)
  lay()
}

/** One act. Without internet it waits if it can; `later` says so. A refusal is thrown, so the screen can show it or ask. */
export async function act(type: string, data: Row, opt: { quick?: boolean } = {}): Promise<Row & { later?: boolean }> {
  const a: Act = { uuid: uuid(), type, data, at: new Date().toISOString() }
  const may = OFFLINE.has(type)
  // While older work waits, new work goes behind it, or a later mark could be covered by an older one.
  if (may && (!net.on || queue.length || opt.quick)) { await wait(a); if (net.on) void flush(); return { later: true, no: a.data.no } }
  try {
    const r = await post('acts', { acts: [a] }, may ? 9000 : 60000)
    seen(true)
    const d = r.done[0]
    if (!d.ok) throw new Refused(d.error, 422)
    await count(d.result?.no)
    void pull()
    return d.result ?? {}
  } catch (e) {
    if (!(e instanceof Silent)) throw e
    seen(false)
    if (!may) throw new Refused({ code: 'OFFLINE', bn: 'এই কাজের জন্য ইন্টারনেট লাগবে। সংযোগ দেখে আবার চেষ্টা করুন।', en: 'This needs the internet. Check the connection and try again.' }, 0)
    // The server may have written it before the line broke. The same uuid goes again, so nothing happens twice.
    await wait(a)
    return { later: true, no: a.data.no }
  }
}

let sending: Promise<void> | null = null
let told: (e: string) => void = () => {}
export const onRefused = (f: (e: string) => void) => { told = f }
export const flush = () => sending ??= (async () => {
  try {
    await files()
    while (queue.length) {
      const some = queue.slice(0, 25)
      const r = await post('acts', { acts: some }, 60000)
      for (const [i, d] of r.done.entries()) {
        await db!.delete('queue', some[i].uuid)
        await count(d.result?.no)
        if (d.result?.conflict) told(some[i].type)
      }
      queue = queue.filter((a) => !some.includes(a))
    }
    seen(true)
    await pull(true)
  } catch (e) { if (e instanceof Silent) seen(false); else if (!(e instanceof Refused)) throw e } finally { sending = null; lay() }
})()

// ------------------------------------------------------------------ pictures and voices
/** A file goes up at once, or waits with the acts. Its uuid is known from the start. */
export async function upload(file: Blob, subject: string, subject_uuid: string, student?: string | null): Promise<string> {
  const f = { uuid: uuid(), subject, subject_uuid, student: student ?? null, type: file.type, bytes: Array.from(new Uint8Array(await file.arrayBuffer())) }
  if (net.on) try { await send(f); return f.uuid } catch (e) { if (!(e instanceof Silent)) throw e; seen(false) }
  await db!.put('files', await seal(f), f.uuid)
  return f.uuid
}
type Kept = { uuid: string; subject: string; subject_uuid: string; student: string | null; type: string; bytes: number[] }
async function send(f: Kept) {
  const d = new FormData()
  for (const k of ['uuid', 'subject', 'subject_uuid'] as const) d.append(k, f[k])
  if (f.student) d.append('student', f.student)
  d.append('file', new Blob([new Uint8Array(f.bytes)], { type: f.type }), 'file')
  await post('files', d)
}
async function files() { for (const k of await db!.getAllKeys('files')) { const f = await open<Kept>(await db!.get('files', k)); try { if (f) await send(f) } catch (e) { if (e instanceof Silent) throw e } await db!.delete('files', k) } }
export const local = async (id: string): Promise<Blob | null> => { const f = await open<Kept>(await db!.get('files', id)); return f ? new Blob([new Uint8Array(f.bytes)], { type: f.type }) : null }

// ------------------------------------------------------------------ what changed on the server
let staff = true
export const forStaff = (x: boolean) => { staff = x }
let pulling: Promise<void> | null = null, again = false
export function pull(inside = false): Promise<void> {
  if (pulling) { again = true; return pulling }
  pulling = (async () => {
    net.busy = true
    try {
      if (!staff) { family = await get('family', 40000); await keep('family', family) }
      else {
        let at: string | null = null
        const changed = new Set<string>()
        net.first = rev === 0
        let upto = rev, now = scope
        do {
          const p: Row = await get(`feed?since=${rev}${at ? `&at=${at}` : ''}`, 60000)
          if (rev && scope && p.scope !== scope) { await wipe(); changed.clear(); at = null; now = p.scope; net.first = true; scope = p.scope; continue }
          for (const [table, rows] of Object.entries(p.rows as Record<string, Row[]>)) for (const r of rows) { put(table, r); changed.add(bucket(table, r.uuid)) }
          at = p.next; upto = p.rev; now = p.scope
          if (net.first) ring()
          if (!at) break
        } while (true)
        rev = upto; scope = now
        net.at = nowIso()
        await write(changed)
      }
      net.at = nowIso()
      seen(true)
    } catch (e) { if (e instanceof Silent) seen(false); else if (!(e instanceof Refused)) throw e } finally { net.busy = false; net.first = false; pulling = null; if (!inside) lay(); else ring() }
    if (again) { again = false; await pull(inside) }
  })()
  return pulling
}
export const fresh = () => rev
export const seen = (on: boolean) => { if (net.on !== on) { net.on = on; ring() } }
window.addEventListener('online', () => { seen(true); void flush() })
window.addEventListener('offline', () => seen(false))
