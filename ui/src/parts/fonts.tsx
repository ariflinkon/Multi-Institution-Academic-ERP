import { useEffect } from 'react'
import fonts from '../fonts.json'
import { ROOT } from '../lib/api'
import type { Letters } from '../lib/types'
import { t } from '../lib/words'
import { Icon } from './icons'

type Kept = Record<string, { name: string; heading?: boolean; files: { file: string; weight: string; set: 'bengali' | 'latin' }[] }>
const LIST = fonts.fonts as unknown as Kept, here = new Set<string>()
/** Every font of the list, so that its name can be written in itself. Each comes from our own server. */
function bring() { for (const f of Object.values(LIST)) for (const x of f.files) if (!here.has(x.file)) { here.add(x.file); document.fonts.add(new FontFace(f.name, `url(${JSON.stringify(`${ROOT}/fonts/${x.file}`)}) format("woff2")`, { weight: x.weight, unicodeRange: fonts.ranges[x.set], display: 'swap' })) } }
export const lettersOf = (body: string, heading: string): Letters => ({ body, heading, stack: `'${LIST[body].name}'`, heading_stack: `'${LIST[heading].name}'`, faces: [...new Set([body, heading])].flatMap((k) => LIST[k].files.map((x) => ({ family: LIST[k].name, weight: x.weight, url: `${ROOT}/fonts/${x.file}`, range: fonts.ranges[x.set] }))) })
export function FontList({ now, set, keys, heading }: { now: string; set: (k: string) => void; keys: string[]; heading?: boolean }) {
  useEffect(bring, [])
  return <div className="fontlist" role="radiogroup">{keys.map((k) => <button key={k} type="button" role="radio" aria-checked={k === now} onClick={() => set(k)} style={{ fontFamily: `'${LIST[k].name}', 'Google Sans', sans-serif` }}><b style={{ fontWeight: heading ? 700 : 600 }}>{LIST[k].name}</b><span style={{ fontWeight: heading ? 700 : 400 }}>{heading ? t('বার্ষিক পরীক্ষার ফল') : t('উজ্জ্বল, দ্বন্দ্ব, ক্ষুদ্র, শ্রদ্ধা। ১২৩৪ টাকা')}</span>{k === now && <Icon name="check" />}</button>)}</div>
}
