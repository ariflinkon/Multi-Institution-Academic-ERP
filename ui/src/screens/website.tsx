import { useState } from 'react'
import { post, ROOT } from '../lib/api'
import { useMe } from '../lib/me'
import { native } from '../lib/native'
import { act, records } from '../lib/store'
import type { Row } from '../lib/types'
import { t } from '../lib/words'
import { Area, Field, Text, Yes } from '../parts/form'
import { Icon } from '../parts/icons'
import { Btn, LinkBtn, Page, Part, Tabs, submit, useDo } from '../parts/ui'
import { Register } from './records'

type On = 'page' | 'gallery' | 'success' | 'domain'
/** The ready website of the institute: what is on it, pictures, success and an own domain. No code needed. */
export function Website() {
  const { me, i, set: s, is, has, reload } = useMe(), [tab, setTab] = useState<On>('page'), [d, put] = useState<Row>(s.site), [slug, setSlug] = useState(i.slug), { run, busy } = useDo(), set = (x: Row) => put({ ...d, ...x }), url = i.domain ? `https://${i.domain}` : `${ROOT}/s/${i.slug}`
  const save = () => run(async () => { await act('institute.save', { settings: { site: d } }); if (slug !== i.slug) await post('slug', { slug }); await reload(); return true }, t('সেভ হয়েছে'))
  return <Page title={t('ওয়েবসাইট')} sub={url} actions={s.site.on && <><Btn icon="globe" onClick={() => void native.open(url)}>{t('ওয়েবসাইট দেখুন')}</Btn></>}>
    <Tabs now={tab} set={setTab} all={[['page', t('পাতার লেখা')], ['gallery', t('গ্যালারি')], ['success', t('সাফল্য')], ...(me.member.role === 'owner' ? [['domain', t('নিজের ডোমেইন')] as [On, string]] : [])]} />
    {tab === 'page' && <form className="stack" onSubmit={submit(() => void save())}>
      <Part><div className="stack"><Yes value={d.on} set={(on) => set({ on })}>{t('ওয়েবসাইট চালু')}</Yes><Field label={t('ওয়েব ঠিকানা')} hint={`${ROOT}/s/${slug}`}><Text dir="ltr" minLength={4} maxLength={40} pattern="[a-zA-Z0-9\-]+" value={slug} set={setSlug} /></Field><Field label={t('প্রতিষ্ঠানের পরিচয়')}><Area rows={5} value={d.about} set={(about) => set({ about })} /></Field><Field label={t('{head} এর কথা')}><Area rows={4} value={d.head_word} set={(head_word) => set({ head_word })} /></Field></div></Part>
      <Part title={t('কী কী থাকবে')}><div className="stack tight"><Yes value={d.admission} set={(admission) => set({ admission })}>{t('অনলাইন ভর্তির আবেদন')}</Yes>{has('exams') && <Yes value={d.result} set={(result) => set({ result })}>{t('ফল দেখা (রোল ও গোপন পিন দিয়ে)')}</Yes>}</div></Part>
      <Part title={t('লিংক')}><div className="stack"><Field label={t('Google Maps লিংক')}><Text type="url" value={d.map} set={(map) => set({ map })} /></Field><Field label={t('Facebook পেজ')}><Text type="url" value={d.facebook} set={(facebook) => set({ facebook })} /></Field><Field label={t('YouTube')}><Text type="url" value={d.youtube} set={(youtube) => set({ youtube })} /></Field></div></Part>
      <Part title={t('অন্য পাতা থেকে যা আসে')}><div className="linkgrid"><LinkBtn at="/notices" icon="notice">{t('নোটিশ')}</LinkBtn><LinkBtn at="/staff" icon="people">{t('শিক্ষকের তালিকা')}</LinkBtn>{is('coaching') && <LinkBtn at="/records/course" icon="grid">{t('কোর্স')}</LinkBtn>}</div><small>{t('নোটিশ, শিক্ষক বা কোর্সের ফর্মে "ওয়েবসাইটে দেখাবে" টিক দিলে এখানে আসবে।')}</small></Part>
      <Btn type="submit" kind="main" icon="check" busy={busy}>{t('সেভ করুন')}</Btn></form>}
    {tab === 'gallery' && <><Rule>{t('ছবিতে শিক্ষার্থী থাকলে তাদের নাম বাছুন। যার লিখিত সম্মতি নেই, তার ছবি ওয়েবসাইটে দেখানো হবে না।')}</Rule><Register kind="gallery" rows={records('gallery')} /></>}
    {tab === 'success' && <><Rule>{t('শুধু ফল প্রকাশের সম্মতি দেওয়া শিক্ষার্থী দেখানো হবে। সম্মতি তুলে নিলে নামও সরে যাবে। সত্যি ফল লিখুন।')}</Rule><Register kind="success" rows={records('success')} /></>}
    {tab === 'domain' && <Domain />}
  </Page>
}
const Rule = ({ children }: { children: string }) => <div className="warnbox"><Icon name="info" /><span>{children}</span></div>
function Domain() {
  const { i, set: s, door, reload } = useMe(), [name, setName] = useState<string>(i.domain ?? s.site.domain ?? ''), [got, setGot] = useState<Row | null>(null), { run, busy } = useDo(), ask = (check: boolean, good: string) => run(async () => { const r = await post('domain', { domain: name, check }); setGot(r.wanted ? r : null); await reload(); return r }, good)
  return <Part title={t('নিজের ডোমেইন')}><form className="stack" onSubmit={submit(() => void ask(false, t('এবার নিচের রেকর্ড দুটি যোগ করুন')))}><Field label={t('ডোমেইন')}><Text dir="ltr" placeholder="www.example.edu.bd" value={name} set={setName} /></Field><div className="row"><Btn type="submit" busy={busy} disabled={!name}>{t('নির্দেশনা দেখুন')}</Btn>{i.domain && <Btn kind="danger" busy={busy} onClick={() => run(async () => { await post('domain', { domain: null }); setName(''); setGot(null); await reload(); return true }, t('ডোমেইন সরানো হয়েছে'))}>{t('ডোমেইন সরান')}</Btn>}</div>
    {got && <><p>{t('যেখান থেকে ডোমেইন কিনেছেন, সেখানকার DNS সেটিংসে এই TXT রেকর্ড যোগ করুন।')}</p><div className="lines box"><div className="line"><span>TXT</span><b dir="ltr">{got.host}</b></div><div className="line"><span>{t('মান')}</span><b dir="ltr">{got.sign}</b></div></div><Btn kind="main" busy={busy} onClick={() => ask(true, t('ডোমেইন যাচাই হয়েছে'))}>{t('যাচাই করুন')}</Btn><p className="mute">{t('যাচাইয়ের পর ডোমেইনটি আমাদের হোস্টিংয়ে যুক্ত করতে সাপোর্টে জানান।')} {door.support.support_whatsapp}</p></>}</form></Part>
}
