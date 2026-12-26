import { useSyncExternalStore } from 'react'
import { PIECES } from '../words/pieces'

export type Lang = 'bn' | 'en' | 'ar'
/** The languages that can be chosen: those with a complete list in words/. */
export const LANGS: [Lang, string][] = [['bn', 'বাংলা'], ['en', 'English'], ['ar', 'العربية']]
let lang: Lang = 'bn'
let dict: Record<string, string> = {}
let own: Record<string, string> = {}
const heard = new Set<() => void>()
let turn = 0
const ring = () => { turn++; heard.forEach((f) => f()) }

export async function speak(to: Lang) {
  dict = to === 'bn' ? {} : (to === 'en' ? await import('../words/en') : await import('../words/ar')).default
  lang = to
  document.documentElement.lang = to
  document.documentElement.dir = to === 'ar' ? 'rtl' : 'ltr'
  ring()
}
export const language = () => lang
export const useLang = () => useSyncExternalStore((f) => { heard.add(f); return () => heard.delete(f) }, () => turn)
/** The words of the institute: ক্লাস/জামাত/ব্যাচ, শিক্ষক/উস্তাদ. */
export const ownWords = (w: Record<string, string>) => { own = w; ring() }
export const w = (k: string) => { const x = own[k] ?? k; return dict[x] ?? x }

/** {0}, {1} … are filled in; {group}, {student}, {teacher} … are the words of the institute. */
export function t(text: string, ...fill: (string | number | null | undefined)[]): string {
  return (dict[text] ?? text).replace(/\{(\w+)\}/g, (_, k: string) => /^\d+$/.test(k) ? String(fill[+k] ?? '') : w(k))
}
/** A text the server put together, such as the label of a bill (জানুয়ারি ২০২৬ মাসিক বেতন): the known parts are translated, names stay as they are. */
export function made(text?: string | null): string {
  if (!text || lang === 'bn') return text ?? ''
  if (dict[text]) return t(text)
  const known = PIECES[lang]
  return n(text.replace(MADE, (x) => known[x] ?? dict[x] ?? x).replace(/[০-৯]/g, (d) => String(BN.indexOf(d))))
}
/** What the server refuses, in the language of the reader. */
export const told = (x: { bn?: string; en?: string }): string | undefined => lang === 'bn' ? x.bn ?? x.en : (lang === 'ar' && x.bn && dict[x.bn]) || (x.en ?? x.bn)
// Only whole words, so that মে in মেহেদী stays a name.
const MADE = new RegExp(`(?<![\\p{L}\\p{M}])(?:${Object.keys(PIECES.en).sort((a, b) => b.length - a.length).map((x) => x.replace(/[()]/g, '\\$&')).join('|')})(?![\\p{L}\\p{M}])`, 'gu')
const BN = '০১২৩৪৫৬৭৮৯', AR = '٠١٢٣٤٥٦٧٨٩'
/** Digits as they are written in the chosen language. */
export const n = (x: string | number | null | undefined): string => x === null || x === undefined ? '' : lang === 'en' ? String(x) : String(x).replace(/\d/g, (d) => (lang === 'ar' ? AR : BN)[+d])
/** What somebody types, in any digits, as a plain number. */
export const plain = (s: string): string => s.replace(/[০-৯]/g, (d) => String(BN.indexOf(d))).replace(/[٠-٩]/g, (d) => String(AR.indexOf(d))).replace(/,/g, '')
const group = (s: string) => { const [a, b] = s.split('.'); const m = a.length > 3 ? a.slice(0, -3).replace(/\B(?=(\d\d)+(?!\d))/g, ',') + ',' + a.slice(-3) : a; return b ? `${m}.${b}` : m }
/** Paisa as taka: ৳ ১২,৫০০ */
export function taka(paisa: number | null | undefined): string {
  const p = Math.round(paisa ?? 0), a = Math.abs(p)
  return (p < 0 ? '−' : '') + '৳' + n(group(a % 100 ? (a / 100).toFixed(2) : String(a / 100)))
}
export const num = (x: number | string | null | undefined, most = 2) => x === null || x === undefined || x === '' ? '' : n(String(+(+x).toFixed(most)))

// ------------------------------------------------------------------ days
const MONTHS = { bn: ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'], en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'], ar: ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'] }
const DAYS = { bn: ['রবি', 'সোম', 'মঙ্গল', 'বুধ', 'বৃহস্পতি', 'শুক্র', 'শনি'], en: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], ar: ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'] }
const HIJRI = { bn: ['মুহাররম', 'সফর', 'রবিউল আউয়াল', 'রবিউস সানি', 'জুমাদাল উলা', 'জুমাদাস সানি', 'রজব', 'শাবান', 'রমজান', 'শাওয়াল', 'জিলকদ', 'জিলহজ'], en: ['Muharram', 'Safar', 'Rabi I', 'Rabi II', 'Jumada I', 'Jumada II', 'Rajab', 'Shaban', 'Ramadan', 'Shawwal', 'Dhul Qadah', 'Dhul Hijjah'], ar: ['محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة', 'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة'] }
const BANGLA = { bn: ['বৈশাখ', 'জ্যৈষ্ঠ', 'আষাঢ়', 'শ্রাবণ', 'ভাদ্র', 'আশ্বিন', 'কার্তিক', 'অগ্রহায়ণ', 'পৌষ', 'মাঘ', 'ফাল্গুন', 'চৈত্র'], en: ['Boishakh', 'Joishtho', 'Asharh', 'Srabon', 'Bhadro', 'Ashwin', 'Kartik', 'Ogrohayon', 'Poush', 'Magh', 'Falgun', 'Choitro'], ar: ['بويشاخ', 'جويشتو', 'آشار', 'شرابون', 'بهادرو', 'آشوين', 'كارتيك', 'أغروهايون', 'بوش', 'ماغ', 'فالغون', 'تشويترو'] }
const pad = (x: number) => String(x).padStart(2, '0')
export const iso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
export const today = () => iso(new Date())
export const clock = () => { const d = new Date(); return `${pad(d.getHours())}:${pad(d.getMinutes())}` }
export const nowIso = () => `${today()}T${clock()}`
const at = (day: string) => { const [y, m, d] = day.split('-').map(Number); return new Date(y, m - 1, d) }
export const plus = (day: string, days: number) => { const d = at(day); d.setDate(d.getDate() + days); return iso(d) }
export const between = (a: string, b: string) => Math.round((at(b).getTime() - at(a).getTime()) / 864e5)
export const weekday = (day: string) => at(day).getDay()
export const dayName = (i: number) => DAYS[lang][i]
export const monthName = (i: number) => MONTHS[lang][i]
export const day = (d?: string | null, year = true): string => { if (!d) return ''; const x = at(d.slice(0, 10)); return `${n(x.getDate())} ${MONTHS[lang][x.getMonth()]}${year ? ' ' + n(x.getFullYear()) : ''}` }
export const month = (m?: string | null): string => m ? `${MONTHS[lang][+m.slice(5, 7) - 1]} ${n(m.slice(0, 4))}` : ''
export const thisMonth = () => today().slice(0, 7)
export const addMonth = (m: string, by: number) => { const d = new Date(+m.slice(0, 4), +m.slice(5, 7) - 1 + by, 1); return iso(d).slice(0, 7) }
export const lastDay = (m: string) => new Date(+m.slice(0, 4), +m.slice(5, 7), 0).getDate()
/** 14:05 => দুপুর ২:০৫ */
export function hour(h?: string | null): string {
  if (!h) return ''
  const [a, b] = h.split(':'), x = +a
  if (lang !== 'bn') return `${n(x % 12 || 12)}:${n(b)} ${lang === 'en' ? (x < 12 ? 'am' : 'pm') : (x < 12 ? 'ص' : 'م')}`
  return `${x < 4 ? 'রাত' : x < 6 ? 'ভোর' : x < 12 ? 'সকাল' : x < 15 ? 'দুপুর' : x < 18 ? 'বিকাল' : x < 20 ? 'সন্ধ্যা' : 'রাত'} ${n(x % 12 || 12)}:${n(b)}`
}
export const moment = (s?: string | null) => { if (!s) return ''; const d = new Date(s); return `${day(iso(d), false)}, ${hour(`${pad(d.getHours())}:${pad(d.getMinutes())}`)}` }
/** The moon is looked at, not computed: the institute can move the date by a day or two. */
export function hijri(d: string, shift = 0): string {
  const x = at(plus(d, shift))
  const p = Object.fromEntries(new Intl.DateTimeFormat('en-u-ca-islamic-umalqura-nu-latn', { day: 'numeric', month: 'numeric', year: 'numeric' }).formatToParts(x).map((q) => [q.type, q.value]))
  return `${n(p.day)} ${HIJRI[lang][+p.month - 1]} ${n(parseInt(p.year))}`
}
/** The Bangla calendar as the Bangla Academy fixed it: six months of 31 days, five of 30, Falgun of 29 or 30. */
export function bangla(d: string): string {
  const x = at(d), y = x.getFullYear(), start = new Date(y, 3, 14), year = x < start ? y - 1 : y, from = new Date(year, 3, 14)
  let left = Math.round((x.getTime() - from.getTime()) / 864e5)
  const leap = new Date(year + 1, 1, 29).getMonth() === 1
  const len = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, leap ? 30 : 29, 30]
  let m = 0
  while (left >= len[m]) left -= len[m++]
  return `${n(left + 1)} ${BANGLA[lang][m]} ${n(year - 593)}`
}
export const age = (born?: string | null) => { if (!born) return null; const a = at(born), b = new Date(); return b.getFullYear() - a.getFullYear() - (b < new Date(b.getFullYear(), a.getMonth(), a.getDate()) ? 1 : 0) }
