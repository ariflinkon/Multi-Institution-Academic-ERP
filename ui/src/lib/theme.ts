import type { Letters, Me } from './types'

/** Helper colours of the four families. Dark words stand on orange, sky and gold; white ones on blue and pink. */
const KIN: Record<string, [string, string, string, string]> = {
  kg: ['#F28C28', '#4BA3D9', '#FDF0E1', '#17211C'], school: ['#2456A6', '#2456A6', '#E7EEFA', '#FFFFFF'],
  madrasa: ['#B8862B', '#B8862B', '#F7F0DF', '#17211C'], coaching: ['#A8326E', '#A8326E', '#F8E6EF', '#FFFFFF'],
}
const mix = (a: string, b: string, n: number) => '#' + [1, 3, 5].map((i) => Math.round(parseInt(a.slice(i, i + 2), 16) * (1 - n) + parseInt(b.slice(i, i + 2), 16) * n).toString(16).padStart(2, '0')).join('')

let faces: FontFace[] = []
export function letters(l: Letters) {
  const add = l.faces.map((f) => new FontFace(f.family, `url(${JSON.stringify(f.url)}) format("woff2")`, { weight: f.weight, unicodeRange: f.range, display: 'swap' }))
  add.forEach((f) => document.fonts.add(f))
  faces.forEach((f) => document.fonts.delete(f))
  faces = add
  const s = document.documentElement.style
  s.setProperty('--body', `${l.stack}, 'Google Sans', sans-serif`)
  s.setProperty('--head', `${l.heading_stack}, 'Google Sans', sans-serif`)
}

export function colours(main: string, family?: string) {
  const s = document.documentElement.style
  s.setProperty('--main', main); s.setProperty('--main-deep', mix(main, '#000000', .32)); s.setProperty('--main-soft', mix(main, '#ffffff', .88))
  const k = KIN[family ?? ''] ?? KIN.school
  ;['--kin', '--kin-2', '--kin-soft', '--on-kin'].forEach((n, i) => s.setProperty(n, k[i]))
  document.documentElement.dataset.family = family ?? ''
  document.querySelector('meta[name=theme-color]')?.setAttribute('content', main)
}

export const size = (z: string) => { document.documentElement.style.fontSize = { s: '15px', m: '16px', l: '18.5px' }[z] ?? '16px' }

export function wear(me: Me, main: string) { letters(me.letters); colours(main, me.institute.families[0]); size(me.size) }
