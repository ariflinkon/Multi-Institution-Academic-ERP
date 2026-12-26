/*
 * The answer sheet: where everything stands on A4, in millimetres, and how a photo of it is read. The same numbers print and read the sheet.
 * Reading happens on the phone, without internet. Whatever is not clear is a doubt for the teacher; it is never decided here.
 */
export const LETTERS = ['a', 'b', 'c', 'd'] as const, BN = ['ক', 'খ', 'গ', 'ঘ'], DIGITS = 5, ROWS = 25
export const CORNERS: Pt[] = [[12, 12], [198, 12], [198, 285], [12, 285]], SIDE = 8, WAY: Pt = [26, 12], R = 2.35
type Pt = [number, number]
export type Gray = { w: number; h: number; d: Uint8Array | Uint8ClampedArray }
export const rollAt = (place: number, digit: number): Pt => [24 + place * 7, 58 + digit * 5.8]
export const setAt = (i: number): Pt => [76 + i * 9, 64]
export const answerAt = (n: number, i: number): Pt => [31 + Math.floor((n - 1) / ROWS) * 45 + i * 7.6, 127 + ((n - 1) % ROWS) * 6.1]

// ------------------------------------------------------------------ from a photo to the four corners
export function gray(rgba: Uint8ClampedArray, w: number, h: number): Gray { const d = new Uint8Array(w * h); for (let i = 0, j = 0; i < d.length; i++, j += 4) d[i] = (rgba[j] * 77 + rgba[j + 1] * 150 + rgba[j + 2] * 29) >> 8; return { w, h, d } }

/** Dark against what is around it, so a shadow over half of the paper does no harm. */
function dark(g: Gray): Uint8Array {
  const { w, h, d } = g, sum = new Float64Array((w + 1) * (h + 1)), out = new Uint8Array(w * h), r = Math.round(w / 12)
  for (let y = 0; y < h; y++) { let row = 0; for (let x = 0; x < w; x++) { row += d[y * w + x]; sum[(y + 1) * (w + 1) + x + 1] = sum[y * (w + 1) + x + 1] + row } }
  for (let y = 0; y < h; y++) { const y0 = Math.max(0, y - r), y1 = Math.min(h, y + r); for (let x = 0; x < w; x++) { const x0 = Math.max(0, x - r), x1 = Math.min(w, x + r); const m = (sum[y1 * (w + 1) + x1] - sum[y0 * (w + 1) + x1] - sum[y1 * (w + 1) + x0] + sum[y0 * (w + 1) + x0]) / ((x1 - x0) * (y1 - y0)); out[y * w + x] = d[y * w + x] < m * .72 ? 1 : 0 } }
  return out
}
type Spot = { x: number; y: number; area: number }
/** Full, compact dark spots: the squares in the corners are among them. */
function spots(b: Uint8Array, w: number, h: number): Spot[] {
  const seen = new Uint8Array(b.length), stack = new Int32Array(b.length), all: Spot[] = [], least = (w * .012) ** 2, most = (w * .11) ** 2
  for (let s = 0; s < b.length; s++) {
    if (!b[s] || seen[s]) continue
    let n = 0, top = 0, sx = 0, sy = 0, xx = 0, yy = 0, xy = 0, x0 = w, x1 = 0, y0 = h, y1 = 0
    stack[top++] = s; seen[s] = 1
    while (top) {
      const p = stack[--top], x = p % w, y = (p / w) | 0
      n++; sx += x; sy += y; xx += x * x; yy += y * y; xy += x * y
      if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y
      if (x > 0 && b[p - 1] && !seen[p - 1]) { seen[p - 1] = 1; stack[top++] = p - 1 }
      if (x < w - 1 && b[p + 1] && !seen[p + 1]) { seen[p + 1] = 1; stack[top++] = p + 1 }
      if (y > 0 && b[p - w] && !seen[p - w]) { seen[p - w] = 1; stack[top++] = p - w }
      if (y < h - 1 && b[p + w] && !seen[p + w]) { seen[p + w] = 1; stack[top++] = p + w }
    }
    if (n < least || n > most) continue
    const mx = sx / n, my = sy / n, a = xx / n - mx * mx, c = yy / n - my * my, q = xy / n - mx * my
    const mean = (a + c) / 2, off = Math.sqrt(((a - c) / 2) ** 2 + q * q), long = mean + off, short = mean - off
    // A full square has a spread of side²/12 both ways; a long line or a ring has not.
    if (short <= 0 || long / short > 2.4) continue
    if (n / (12 * Math.sqrt(long * short)) < .82) continue
    all.push({ x: mx, y: my, area: n })
  }
  return all
}
/** The map from the paper to the photo, from four points. */
export function warp(from: Pt[], to: Pt[]): number[] {
  const m: number[][] = []
  for (let i = 0; i < 4; i++) { const [x, y] = from[i], [u, v] = to[i]; m.push([x, y, 1, 0, 0, 0, -u * x, -u * y, u], [0, 0, 0, x, y, 1, -v * x, -v * y, v]) }
  for (let c = 0; c < 8; c++) {
    let p = c
    for (let r = c + 1; r < 8; r++) if (Math.abs(m[r][c]) > Math.abs(m[p][c])) p = r
    ;[m[c], m[p]] = [m[p], m[c]]
    for (let r = 0; r < 8; r++) if (r !== c) { const f = m[r][c] / m[c][c]; for (let k = c; k < 9; k++) m[r][k] -= f * m[c][k] }
  }
  return [...m.map((r, i) => r[8] / r[i]), 1]
}
export const put = (k: number[], [x, y]: Pt): Pt => { const z = k[6] * x + k[7] * y + 1; return [(k[0] * x + k[1] * y + k[2]) / z, (k[3] * x + k[4] * y + k[5]) / z] }

/** The mean light in a round spot of the paper. */
function light(g: Gray, k: number[], at: Pt, from: number, to: number): number {
  let sum = 0, n = 0
  for (const r of [from + (to - from) * .15, from + (to - from) * .55, from + (to - from) * .95]) for (let a = 0; a < 16; a++) {
    const [x, y] = put(k, [at[0] + r * Math.cos(a * Math.PI / 8), at[1] + r * Math.sin(a * Math.PI / 8)]), i = Math.round(x), j = Math.round(y)
    if (i < 0 || j < 0 || i >= g.w || j >= g.h) continue
    sum += g.d[j * g.w + i]; n++
  }
  return n ? sum / n : 255
}
export function corners(g: Gray): number[] | null {
  const all = spots(dark(g), g.w, g.h).sort((a, b) => b.area - a.area).slice(0, 26)
  let best: number[] | null = null, top = Infinity
  const dist = (a: Spot, b: Spot) => Math.hypot(a.x - b.x, a.y - b.y)
  for (let a = 0; a < all.length; a++) for (let b = a + 1; b < all.length; b++) for (let c = b + 1; c < all.length; c++) for (let d = c + 1; d < all.length; d++) {
    const four = [all[a], all[b], all[c], all[d]]
    if (all[a].area > all[d].area * 3.2) continue
    const mx = (four[0].x + four[1].x + four[2].x + four[3].x) / 4, my = (four[0].y + four[1].y + four[2].y + four[3].y) / 4
    const o = four.sort((p, q) => Math.atan2(p.y - my, p.x - mx) - Math.atan2(q.y - my, q.x - mx))
    const s = [dist(o[0], o[1]), dist(o[1], o[2]), dist(o[2], o[3]), dist(o[3], o[0])]
    if (Math.min(...s) < g.w * .3) continue
    const e1 = s[0] / s[2], e2 = s[1] / s[3], flat = (s[0] + s[2]) / (s[1] + s[3]), way = flat > 1 ? flat : 1 / flat
    if (e1 < .62 || e1 > 1.62 || e2 < .62 || e2 > 1.62 || way < 1.15 || way > 1.95) continue
    const area = (all[a].area + all[d].area) / 2, want = ((s[0] + s[2]) / 2 * ((s[1] + s[3]) / 2)) * SIDE * SIDE / (186 * 273)
    if (area / want < .45 || area / want > 2.2) continue
    for (let turn = 0; turn < 4; turn++) {
      const p = [0, 1, 2, 3].map((i) => o[(i + turn) % 4])
      if (dist(p[0], p[1]) > dist(p[1], p[2])) continue
      const k = warp(CORNERS, p.map((q) => [q.x, q.y] as Pt))
      // Each place is compared with the paper right beside it, so a shadow over one side does not turn the sheet around.
      const beside = (at: Pt) => light(g, k, at, 0, 1.3) / Math.max(1, light(g, k, at, 3.4, 4.4))
      if (beside(WAY) > .7 || beside([184, 285]) < .7) continue
      const score = Math.abs(Math.log(way / (273 / 186))) + Math.abs(Math.log(e1)) + Math.abs(Math.log(e2)) + Math.abs(Math.log(area / want)) * .5
      if (score < top) { top = score; best = k }
    }
  }
  return best
}

// ------------------------------------------------------------------ reading
/** 0: empty paper, 1: as dark as the squares in the corners. */
function full(g: Gray, k: number[], at: Pt, black: number): number { const white = light(g, k, at, R + .55, R + 1.1), inside = light(g, k, at, 0, R * .72); return Math.max(0, Math.min(1, (white - inside) / Math.max(20, white - black))) }
export type Doubt = { n: number; why: 'two' | 'faint'; marks: string[] }
export type Read = { k: number[]; roll: number | null; rollSure: boolean; set: string | null; setSure: boolean; answers: Record<number, string>; doubts: Doubt[]; empty: number }
const YES = .52, MAYBE = .27
export function read(g: Gray, count: number, sets: number): Read | null {
  const k = corners(g)
  if (!k) return null
  const black = CORNERS.reduce((x, c) => x + light(g, k, c, 0, 2.5), 0) / 4
  const pick = (all: number[]) => ({ yes: all.flatMap((x, i) => x >= YES ? [i] : []), maybe: all.flatMap((x, i) => x >= MAYBE && x < YES ? [i] : []) })
  // The number: empty places in front are allowed, a gap or two marks in one place are not.
  let roll = '', sure = true
  for (let p = 0; p < DIGITS; p++) { const { yes, maybe } = pick(Array.from({ length: 10 }, (_, d) => full(g, k, rollAt(p, d), black))); if (yes.length === 1 && !maybe.length) roll += yes[0]; else if (!yes.length && !maybe.length) { if (roll) sure = false } else sure = false }
  const s = sets > 1 ? pick(Array.from({ length: sets }, (_, i) => full(g, k, setAt(i), black))) : { yes: [0], maybe: [] }
  const answers: Record<number, string> = {}, doubts: Doubt[] = []
  let empty = 0
  for (let n = 1; n <= count; n++) {
    const { yes, maybe } = pick(LETTERS.map((_, i) => full(g, k, answerAt(n, i), black)))
    if (yes.length === 1 && !maybe.length) answers[n] = LETTERS[yes[0]]
    else if (!yes.length && !maybe.length) empty++
    else doubts.push({ n, why: yes.length + maybe.length > 1 ? 'two' : 'faint', marks: [...yes, ...maybe].map((i) => LETTERS[i]) })
  }
  return { k, roll: roll && sure ? +roll : null, rollSure: sure && roll !== '', set: s.yes.length === 1 ? BN[s.yes[0]] : null, setSure: s.yes.length === 1 && !s.maybe.length, answers, doubts, empty }
}
/** A piece of the photo, straight again, to show the teacher what is not clear. */
export function piece(src: { width: number; height: number; data: Uint8ClampedArray }, k: number[], x: number, y: number, w: number, h: number, zoom = 8): ImageData {
  const out = new ImageData(Math.round(w * zoom), Math.round(h * zoom))
  for (let j = 0; j < out.height; j++) for (let i = 0; i < out.width; i++) {
    const [u, v] = put(k, [x + i / zoom, y + j / zoom]), a = Math.min(src.width - 1, Math.max(0, Math.round(u))), b = Math.min(src.height - 1, Math.max(0, Math.round(v)))
    out.data.set(src.data.subarray((b * src.width + a) * 4, (b * src.width + a) * 4 + 4), (j * out.width + i) * 4)
  }
  return out
}
