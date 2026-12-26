import { describe, expect, it } from 'vitest'
import { answerAt, CORNERS, put, R, read, rollAt, setAt, SIDE, WAY, warp, type Gray } from './omr'

type Pt = [number, number]
type Sheet = { roll?: string; set?: number; marks: Record<number, number[]>; count?: number; faint?: number[] }
const W = 1100, H = 1500
/** Draws a filled sheet the way a phone sees it: the four corners of the paper lie where `at` says, with a shade over it and noise. */
function photo(s: Sheet, at: Pt[], shade = 0, noise = 0): Gray {
  const k = warp(at, [[0, 0], [210, 0], [210, 297], [0, 297]]), d = new Uint8Array(W * H), count = s.count ?? 30, spots: [number, number, number][] = [], rings: Pt[] = []
  ;(s.roll ?? '00007').split('').forEach((x, p) => { for (let i = 0; i < 10; i++) { const [a, b] = rollAt(p, i); rings.push([a, b]); if (+x === i) spots.push([a, b, 25]) } })
  for (let i = 0; i < 4; i++) { rings.push(setAt(i) as Pt); if ((s.set ?? 0) === i) spots.push([...(setAt(i) as Pt), 25]) }
  for (let n = 1; n <= count; n++) for (let i = 0; i < 4; i++) { const p = answerAt(n, i) as Pt; rings.push(p); if (s.marks[n]?.includes(i)) spots.push([...p, s.faint?.includes(n) ? 165 : 30]) }
  let seed = 7; const rnd = () => { seed = seed * 16807 % 2147483647; return seed / 2147483647 - .5 }
  for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
    const [mx, my] = put(k, [x, y]); let v = 90
    if (mx >= 0 && my >= 0 && mx <= 210 && my <= 297) {
      v = 238
      if (CORNERS.some(([a, b]) => Math.abs(mx - a) <= SIDE / 2 && Math.abs(my - b) <= SIDE / 2) || (Math.abs(mx - WAY[0]) <= 2 && Math.abs(my - WAY[1]) <= 2)) v = 18
    }
    d[y * W + x] = v
  }
  const back = warp([[0, 0], [210, 0], [210, 297], [0, 297]], at)
  const disc = (a: number, b: number, r: number, v: number, hollow = false) => { const [cx, cy] = put(back, [a, b]), q = 16; for (let y = Math.floor(cy - q); y <= cy + q; y++) for (let x = Math.floor(cx - q); x <= cx + q; x++) { if (x < 0 || y < 0 || x >= W || y >= H) continue; const [mx, my] = put(k, [x, y]), e = Math.hypot(mx - a, my - b); if (e <= r && (!hollow || e > r - .22)) d[y * W + x] = v } }
  rings.forEach(([a, b]) => disc(a, b, R, 120, true)); spots.forEach(([a, b, v]) => disc(a, b, R - .15, v))
  if (shade || noise) for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) d[y * W + x] = Math.max(0, Math.min(255, d[y * W + x] * (1 - shade * x / W) + rnd() * noise))
  return { w: W, h: H, d }
}
const flat: Pt[] = [[60, 60], [1040, 60], [1040, 1446], [60, 1446]], all = (count = 30) => Object.fromEntries(Array.from({ length: count }, (_, i) => [i + 1, [i % 4]])), key = (count = 30) => Object.fromEntries(Array.from({ length: count }, (_, i) => [i + 1, 'abcd'[i % 4]]))
const turn = (deg: number): Pt[] => { const a = deg * Math.PI / 180, s = .86; return flat.map(([x, y]) => [550 + s * ((x - 550) * Math.cos(a) - (y - 750) * Math.sin(a)), 750 + s * ((x - 550) * Math.sin(a) + (y - 750) * Math.cos(a))]) }

describe('sheets seen by a phone', () => {
  const good: [string, Pt[], number, number][] = [['flat', flat, 0, 0], ['turned right', turn(6), 0, 0], ['turned left', turn(-8), 0, 0], ['from an angle', [[120, 90], [1000, 60], [1050, 1420], [50, 1400]], 0, 0], ['a shadow', flat, .45, 0], ['grainy', flat, .15, 40], ['turned, shaded, grainy', turn(4), .3, 30]]
  for (const [name, at, shade, noise] of good) it(name, () => { const r = read(photo({ roll: '00123', set: 2, marks: all() }, at, shade, noise), 30, 4)!; expect(r.roll).toBe(123); expect(r.rollSure).toBe(true); expect(r.set).toBe('গ'); expect(r.answers).toEqual(key()); expect(r.doubts).toEqual([]) })
  for (const count of [50, 100]) it(`${count} questions`, () => { const r = read(photo({ marks: all(count), count }, turn(2)), count, 4)!; expect(r.answers).toEqual(key(count)); expect(r.doubts).toEqual([]) })
  it('two circles are asked about and never decided', () => { const r = read(photo({ marks: { ...all(), 5: [0, 2] } }, turn(3)), 30, 4)!; expect(r.doubts.map((d) => [d.n, d.why])).toEqual([[5, 'two']]); expect(r.answers[5]).toBeUndefined() })
  it('an empty answer stays empty', () => { const m: Record<number, number[]> = all(); delete m[9]; delete m[10]; const r = read(photo({ marks: m }, flat), 30, 4)!; expect(r.empty).toBe(2); expect(r.answers[9]).toBeUndefined(); expect(r.doubts).toEqual([]) })
  it('a faint mark is asked about', () => { const r = read(photo({ marks: all(), faint: [12] }, flat), 30, 4)!; expect(r.doubts.some((d) => d.n === 12 && d.why === 'faint')).toBe(true) })
  it('no sheet, no reading', () => expect(read({ w: W, h: H, d: new Uint8Array(W * H).fill(200) }, 30, 4)).toBeNull())
})
