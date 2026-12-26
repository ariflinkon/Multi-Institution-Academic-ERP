import { readdirSync, readFileSync } from 'node:fs'
import { afterEach, beforeAll, expect, it, vi } from 'vitest'
import ar from '../words/ar'
import en from '../words/en'
import { made, ownWords, speak, t, told } from './words'

const src = `${import.meta.dirname}/..`
/** Every text given to t('…'), in every file of the app. */
const asked = new Set(['screens', 'parts', 'lib', '.'].flatMap((d) => readdirSync(`${src}/${d}`).filter((f) => /\.tsx?$/.test(f) && !f.includes('.test.')).flatMap((f) =>
  [...readFileSync(`${src}/${d}/${f}`, 'utf8').matchAll(/\bt\(\s*'((?:[^'\\]|\\.)*)'/g)].map((m) => m[1].replace(/\\(.)/g, (_, c: string) => c === 'n' ? '\n' : c)))).filter((x) => /[\u0980-\u09FF]/.test(x)))
const holes = (x: string) => [...new Set(x.match(/\{\w+\}/g) ?? [])].sort().join()
// Shown to try the letters of a printer or typed as an example, so they stay Bangla.
const STAYS = /^(ক্ষুদ্র, উজ্জ্বল|উজ্জ্বল, দ্বন্দ্ব|১\. বাংলাদেশের)/

beforeAll(() => { vi.stubGlobal('document', { documentElement: {} }) })
afterEach(async () => { await speak('bn'); ownWords({}) })

it.each([['English', en], ['Arabic', ar]])('%s has every text of the app, with the same places to fill in', (_, words) => {
  expect(asked.size).toBeGreaterThan(1800)
  expect([...asked].filter((x) => !words[x] && !STAYS.test(x))).toEqual([])
  expect(Object.entries(words).filter(([k, v]) => holes(k) !== holes(v)).map(([k]) => k)).toEqual([])
  expect(Object.values(words).filter((v) => /[\u0980-\u09FF]/.test(v))).toEqual([])
})
it('says the words of the institute in the chosen language', async () => {
  ownWords({ group: 'জামাত' })
  await speak('en')
  expect(t('সব {group}')).toBe('All: Jamat')
  expect(made('জানুয়ারি ২০২৬ মাসিক বেতন')).toBe('January 2026 Monthly fee')
  expect(made('মেহেদী হাসান')).toBe('মেহেদী হাসান')
  await speak('ar')
  expect(told({ bn: 'এই রোল আরেকজনের আছে।', en: 'Taken.' })).toBe(ar['এই রোল আরেকজনের আছে।'])
  expect(told({ bn: 'অচেনা লেখা ৫', en: 'Something else' })).toBe('Something else')
})
