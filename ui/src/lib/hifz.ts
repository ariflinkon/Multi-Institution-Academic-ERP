import { by, one } from './store'
import type { Row } from './types'
import { between, plus, today } from './words'

const NAMES = 'আল-ফাতিহা,আল-বাকারা,আলে ইমরান,আন-নিসা,আল-মায়িদা,আল-আনআম,আল-আরাফ,আল-আনফাল,আত-তাওবা,ইউনুস,হুদ,ইউসুফ,আর-রাদ,ইবরাহীম,আল-হিজর,আন-নাহল,আল-ইসরা,আল-কাহফ,মারইয়াম,ত্বা-হা,আল-আম্বিয়া,আল-হজ,আল-মুমিনুন,আন-নূর,আল-ফুরকান,আশ-শুআরা,আন-নামল,আল-কাসাস,আল-আনকাবুত,আর-রূম,লুকমান,আস-সাজদা,আল-আহযাব,সাবা,ফাতির,ইয়াসীন,আস-সাফফাত,সোয়াদ,আয-যুমার,গাফির,ফুসসিলাত,আশ-শূরা,আয-যুখরুফ,আদ-দুখান,আল-জাসিয়া,আল-আহকাফ,মুহাম্মাদ,আল-ফাতহ,আল-হুজুরাত,কাফ,আয-যারিয়াত,আত-তূর,আন-নাজম,আল-কামার,আর-রহমান,আল-ওয়াকিয়া,আল-হাদীদ,আল-মুজাদালা,আল-হাশর,আল-মুমতাহিনা,আস-সফ,আল-জুমুআ,আল-মুনাফিকুন,আত-তাগাবুন,আত-তালাক,আত-তাহরীম,আল-মুলক,আল-কলম,আল-হাক্কা,আল-মাআরিজ,নূহ,আল-জিন,আল-মুযযাম্মিল,আল-মুদ্দাসসির,আল-কিয়ামা,আল-ইনসান,আল-মুরসালাত,আন-নাবা,আন-নাযিআত,আবাসা,আত-তাকবীর,আল-ইনফিতার,আল-মুতাফফিফীন,আল-ইনশিকাক,আল-বুরূজ,আত-তারিক,আল-আলা,আল-গাশিয়া,আল-ফজর,আল-বালাদ,আশ-শামস,আল-লাইল,আদ-দুহা,আশ-শারহ,আত-তীন,আল-আলাক,আল-কদর,আল-বাইয়্যিনা,আয-যিলযাল,আল-আদিয়াত,আল-কারিআ,আত-তাকাসুর,আল-আসর,আল-হুমাযা,আল-ফীল,কুরাইশ,আল-মাউন,আল-কাওসার,আল-কাফিরুন,আন-নাসর,আল-মাসাদ,আল-ইখলাস,আল-ফালাক,আন-নাস'
export const SURAS = NAMES.split(',')
export type Para = { para: number; pages: number; have: number; quality: string | null; last: string | null; days: number | null; old: boolean }
export type HifzMap = { paras: Para[]; done: number; pages: number; end: string | null; hear: number[] }

export const said = (student: string) => (by('recites', 'student').get(student) ?? []).filter((r) => r.kind !== 'gone').sort((a, b) => a.day.localeCompare(b.day) || (a.rev ?? 1e15) - (b.rev ?? 1e15))
/** The same as app/Services/Hifz.php, so that the map is there without internet. */
export function mapOf(student: string, set: Row): HifzMap {
  const all = said(student), pages: number[] = set.mushaf?.pages ?? [], known: number[] = one('students', student)?.data?.hifz?.known ?? [], now = today()
  let done = 0
  const paras = pages.map((most, i): Para => {
    const p = i + 1, of = all.filter((r) => r.para === p), have = new Set<number>()
    if (known.includes(p)) for (let x = 1; x <= most; x++) have.add(x)
    for (const r of of) if (r.kind === 'sabaq' && r.quality !== 'weak') for (let x = +r.data.from; x <= Math.min(most, +r.data.to); x++) have.add(x)
    const last = of.at(-1), days = last ? between(last.day.slice(0, 10), now) : null
    done += have.size
    return { para: p, pages: most, have: have.size, quality: last?.quality ?? null, last: last?.day.slice(0, 10) ?? null, days, old: have.size >= most && (days === null || days >= +set.para_days) }
  })
  const sum = pages.reduce((x, y) => x + +y, 0), from = plus(now, -90), recent = all.filter((r) => r.kind === 'sabaq' && r.quality !== 'weak' && r.day.slice(0, 10) >= from), learned = recent.reduce((x, r) => x + (r.data.to - r.data.from + 1), 0), span = recent.length ? Math.max(7, between(recent[0].day.slice(0, 10), now) + 1) : 0
  const hear = paras.filter((p) => p.have >= p.pages && p.days !== 0).sort((a, b) => (b.days ?? 9999) + (b.quality === 'weak' ? 7 : 0) - (a.days ?? 9999) - (a.quality === 'weak' ? 7 : 0)).slice(0, 2).map((p) => p.para)
  return { paras, done, pages: sum, end: learned && done < sum ? plus(now, Math.ceil((sum - done) / (learned / span))).slice(0, 7) : null, hear }
}
/** Where the next new lesson starts: after the one before, or the same again when that one went badly. */
export function nextLesson(student: string, map: HifzMap, pages: number[]): { para: number; from: number; to: number } {
  const all = said(student).filter((r) => r.kind === 'sabaq' && r.day.slice(0, 10) < today()), last = all.at(-1)
  if (!last) { const p = map.paras.find((x) => x.have < x.pages)?.para ?? 1; return { para: p, from: 1, to: 1 } }
  const long = last.data.to - last.data.from
  if (last.quality === 'weak') return { para: last.para, from: last.data.from, to: last.data.to }
  if (last.data.to < pages[last.para - 1]) return { para: last.para, from: last.data.to + 1, to: Math.min(pages[last.para - 1], last.data.to + 1 + long) }
  const before = all.filter((r) => r.para !== last.para).at(-1), down = !!before && before.para > last.para && before.para !== 30
  let p = last.para
  for (let i = 0; i < 30; i++) { p = down ? (p === 1 ? 30 : p - 1) : (p === 30 ? 1 : p + 1); if (map.paras[p - 1].have < map.paras[p - 1].pages) break }
  return { para: p, from: 1, to: Math.min(pages[p - 1], 1 + long) }
}
