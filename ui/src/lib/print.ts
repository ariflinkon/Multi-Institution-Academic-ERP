import QRCode from 'qrcode'
import { APP, ROOT } from './api'
import { dataUrl } from './files'
import { native } from './native'
import type { Letters, Me } from './types'
import { language } from './words'

export const esc = (s: unknown) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!)
const kept = new Map<string, Promise<string>>()
/** Anything a paper needs lies inside it, so it prints the same without internet and in the window of the phone. */
export const inside = (url?: string | null): Promise<string> => { if (!url) return Promise.resolve(''); let p = kept.get(url); if (!p) kept.set(url, p = fetch(url).then((r) => r.ok ? r.blob() : Promise.reject(new Error())).then(dataUrl).catch(() => { kept.delete(url); return '' })); return p }
export const qr = (text: string) => QRCode.toString(text, { type: 'svg', margin: 0, errorCorrectionLevel: 'M' })
export const pageUrl = (me: Me | { institute: { domain?: string | null } }, path: string) => { const d = me.institute.domain; return d ? `https://${d}${path}` : `${ROOT}${path}` }

let faces: { of: Letters; css: Promise<string> } | null = null
function letters(l: Letters): Promise<string> {
  if (faces?.of === l) return faces.css
  const css = Promise.all([...l.faces.map(async (f) => `@font-face{font-family:'${f.family}';font-weight:${f.weight};src:url(${await inside(f.url)}) format('woff2');unicode-range:${f.range}}`),
    inside(`${APP ? '' : ROOT}/fonts/noto-naskh-arabic-arabic-wght-normal.woff2`).then((u) => `@font-face{font-family:'Noto Naskh Arabic';font-weight:400 700;src:url(${u}) format('woff2');unicode-range:U+0600-06FF,U+0750-077F,U+08A0-08FF,U+FB50-FDFF,U+FE70-FEFF}`)]).then((x) => x.join(''))
  faces = { of: l, css }
  return css
}
const CSS = `*{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}body{color:#17211C;font-size:11.5pt;line-height:1.55}h1,h2,h3{font-family:var(--h);line-height:1.5}
h1{font-size:18pt}h2{font-size:14pt}h3{font-size:12pt}table{border-collapse:collapse;width:100%}th,td{border:1px solid #8d9892;padding:3px 7px;text-align:start}th{background:#eef1ef;font-weight:600}.e{text-align:end}.c{text-align:center}.page{break-after:page;position:relative}.page:last-child{break-after:auto}
.head{display:flex;gap:12px;align-items:center;border-bottom:2px solid #17211C;padding-bottom:8px;margin-bottom:12px}.head img{width:58px;height:58px;object-fit:contain}.head>div{flex:1}.head p{font-size:10pt}.qr svg{width:22mm;height:22mm;display:block}.two{display:flex;justify-content:space-between;gap:14px}.signs{display:flex;justify-content:space-between;margin-top:18mm;gap:20px}.signs span{border-top:1px solid #17211C;padding:2px 12px 0;min-width:38mm;text-align:center;font-size:10pt}.small{font-size:9.5pt}.mute{color:#4d5a53}.ar{font-family:'Noto Naskh Arabic';direction:rtl;line-height:2}tr{break-inside:avoid}.void{color:#B3261E;font-weight:700;border:2px solid;padding:2px 10px;display:inline-block;transform:rotate(-4deg)}`
export type Paper = { name: string; body: string; css?: string; wide?: boolean; margin?: string }
export async function whole(p: Paper, l: Letters): Promise<string> {
  return `<!DOCTYPE html><html lang="${language()}" dir="${language() === 'ar' ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><title>${esc(p.name)}</title><style>${await letters(l)}:root{--h:${l.heading_stack},'Google Sans',sans-serif}body{font-family:${l.stack},'Google Sans','Noto Naskh Arabic',sans-serif}@page{size:A4 ${p.wide ? 'landscape' : 'portrait'};margin:${p.margin ?? '12mm'}}${CSS}${p.css ?? ''}</style></head><body>${p.body}</body></html>`
}
/** A4, or "save as PDF" in the same window. */
export async function print(p: Paper, l: Letters) {
  const html = await whole(p, l)
  if (APP) return native.html(p.name, html, !!p.wide)
  const f = document.createElement('iframe')
  f.style.cssText = 'position:fixed;width:0;height:0;border:0;inset-inline-end:0;bottom:0'
  f.srcdoc = html
  document.body.append(f)
  await new Promise((ok) => { f.onload = ok })
  await f.contentDocument!.fonts.ready
  const title = document.title
  document.title = p.name
  f.contentWindow!.focus(); f.contentWindow!.print()
  document.title = title
  setTimeout(() => f.remove(), 60000)
}

// ------------------------------------------------------------------ slips: drawn as a picture, so Bangla and Arabic come out of every printer
export type Line = { l?: string; r?: string; c?: string; size?: number; bold?: boolean; rule?: boolean | 'dash'; gap?: number; qr?: string; pic?: string }
const picture = (src: string): Promise<HTMLImageElement | null> => new Promise((ok) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => ok(null); i.src = src })
export async function draw(lines: Line[], width: number, l: Letters): Promise<HTMLCanvasElement> {
  const k = width / 384, c = document.createElement('canvas'), g = c.getContext('2d')!, pad = 6 * k
  const font = (x: Line) => `${x.bold ? 600 : 400} ${(x.size ?? 21) * k}px ${l.stack}, 'Google Sans', 'Noto Naskh Arabic', sans-serif`
  await document.fonts.load(`600 20px ${l.stack}`, 'অ1').catch(() => {}); await document.fonts.load(`400 20px ${l.stack}`, 'অ1').catch(() => {})
  const wrap = (text: string, room: number) => { const out: string[] = []; for (const part of text.split('\n')) { let now = ''; for (const word of part.split(' ')) { const more = now ? `${now} ${word}` : word; if (g.measureText(more).width > room && now) { out.push(now); now = word } else now = more } out.push(now) } return out }
  const plan: { y: number; f: (y: number) => void }[] = []
  let y = pad
  for (const x of lines) {
    g.font = font(x)
    const high = (x.size ?? 21) * k * 1.5, at = y, f = font(x)
    if (x.gap) { y += x.gap * k; continue }
    if (x.rule) { plan.push({ y: at, f: (v) => { g.setLineDash(x.rule === 'dash' ? [6 * k, 4 * k] : []); g.lineWidth = Math.max(1, 1.5 * k); g.beginPath(); g.moveTo(pad, v + 5 * k); g.lineTo(width - pad, v + 5 * k); g.stroke() } }); y += 11 * k; continue }
    if (x.qr || x.pic) { const s = (x.qr ? 132 : 80) * k, i = await picture(x.qr ? await QRCode.toDataURL(x.qr, { margin: 0, width: 400 }) : x.pic!); if (i) { const w = Math.min(s * 2, s * i.width / i.height); plan.push({ y: at, f: (v) => g.drawImage(i, (width - w) / 2, v, w, s) }); y += s + 8 * k } continue }
    const end = x.r ? g.measureText(x.r).width : 0, rows = wrap(x.c ?? x.l ?? '', width - pad * 2 - (end ? end + 12 * k : 0))
    rows.forEach((row, i) => plan.push({ y: at + i * high, f: (v) => { g.font = f; g.textAlign = x.c ? 'center' : 'left'; g.fillText(row, x.c ? width / 2 : pad, v + high * .72); if (x.r && i === 0) { g.textAlign = 'right'; g.fillText(x.r, width - pad, v + high * .72) } } }))
    y += rows.length * high
  }
  c.width = width; c.height = Math.ceil(y + pad * 3)
  g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.fillStyle = g.strokeStyle = '#000'
  for (const p of plan) p.f(p.y)
  return c
}
/** ESC/POS: the picture in bands, then a cut. */
function raster(c: HTMLCanvasElement): Uint8Array {
  const w = c.width & ~7, d = c.getContext('2d')!.getImageData(0, 0, w, c.height).data, out: number[] = [27, 64]
  for (let y = 0; y < c.height; y += 128) {
    const h = Math.min(128, c.height - y)
    out.push(29, 118, 48, 0, w / 8 & 255, w / 8 >> 8, h & 255, h >> 8)
    for (let j = 0; j < h; j++) for (let i = 0; i < w; i += 8) { let b = 0; for (let k = 0; k < 8; k++) if (d[((y + j) * w + i + k) * 4] < 150) b |= 128 >> k; out.push(b) }
  }
  out.push(27, 100, 4, 29, 86, 66, 0)
  return Uint8Array.from(out)
}
export type Printer = { kind: 'bluetooth' | 'usb' | 'lan' | 'page'; address: string; name: string; wide: boolean }
export const printer = (): Printer | null => { try { return JSON.parse(localStorage.getItem('printer') ?? 'null') } catch { return null } }
export const setPrinter = (p: Printer | null) => p ? localStorage.setItem('printer', JSON.stringify(p)) : localStorage.removeItem('printer')
/** To the small printer of this phone; in a browser through its own print window on a narrow page. */
export async function slip(lines: Line[], l: Letters) {
  const p = printer(), wide = p?.wide ?? false, c = await draw(lines, wide ? 576 : 384, l)
  if (APP && p && p.kind !== 'page') return native.slip(p.kind, p.address, raster(c))
  const mm = wide ? 80 : 58, body = `<img style="width:100%;display:block" src="${c.toDataURL('image/png')}">`
  return print({ name: 'Slip', body, css: `@page{size:${mm}mm ${Math.ceil(c.height / c.width * (mm - 8)) + 12}mm;margin:4mm}` }, l)
}
export const png = async (lines: Line[], l: Letters): Promise<Blob> => { const c = await draw(lines, 760, l); return new Promise((ok) => c.toBlob((b) => ok(b!), 'image/png')) }
