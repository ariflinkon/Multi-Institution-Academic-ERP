import { useEffect, useState } from 'react'
import { blob } from './api'
import { local } from './store'

const kept = new Map<string, string>(), asked = new Map<string, Promise<string>>()
export async function fileUrl(id: string): Promise<string> {
  const old = kept.get(id)
  if (old) return old
  const p = asked.get(id) ?? (async () => { const b = (await local(id)) ?? (await blob(`files/${id}`)); const u = URL.createObjectURL(b); kept.set(id, u); return u })()
  asked.set(id, p)
  try { return await p } finally { asked.delete(id) }
}
export function useFile(id?: string | null) { const [u, set] = useState<string | null>(id ? kept.get(id) ?? null : null); useEffect(() => { let on = true; set(id ? kept.get(id) ?? null : null); if (id) fileUrl(id).then((x) => on && set(x), () => {}); return () => { on = false } }, [id]); return u }
export const dropFiles = () => { kept.forEach((u) => URL.revokeObjectURL(u)); kept.clear() }

/** Pictures of phones are far too big: at most `most` pixels, as JPEG. */
export async function small(file: Blob, most = 1400, square = false): Promise<Blob> {
  const img = await createImageBitmap(file, { imageOrientation: 'from-image' })
  const cut = square ? Math.min(img.width, img.height) : 0, sw = cut || img.width, sh = cut || img.height, k = Math.min(1, most / Math.max(sw, sh))
  const c = document.createElement('canvas'); c.width = Math.round(sw * k); c.height = Math.round(sh * k)
  const g = c.getContext('2d')!; g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height)
  g.drawImage(img, (img.width - sw) / 2, square ? (img.height - sh) * .3 : 0, sw, sh, 0, 0, c.width, c.height)
  return new Promise((ok) => c.toBlob((b) => ok(b!), 'image/jpeg', .84))
}
export const dataUrl = (b: Blob): Promise<string> => new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(r.result as string); r.onerror = no; r.readAsDataURL(b) })
