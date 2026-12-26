import { useState } from 'react'
import { enrolled, groupName, groups, mine, useMe } from '../lib/me'
import { go, to } from '../lib/route'
import { act, all, by, one, uuid } from '../lib/store'
import type { Row } from '../lib/types'
import { moment, n, t } from '../lib/words'
import { Area, Face, FilePick, Photo, StudentPick } from '../parts/form'
import { Icon } from '../parts/icons'
import { Btn, Empty, Mark, Page, Part, Sheet, useDo, useOver } from '../parts/ui'

/** Letters between teachers and guardians, child by child. The head can read them; children are not part of it. */
export function Talks() {
  const [who, setWho] = useState(''), last = [...by('talks', 'student')].filter(([k]) => k && one('students', k)).map(([k, list]) => ({ s: one('students', k)!, x: list.reduce((a, b) => (a.rev ?? 1e15) > (b.rev ?? 1e15) ? a : b) })).sort((a, b) => (b.x.rev ?? 1e15) - (a.x.rev ?? 1e15))
  return <Page title={t('অভিভাবকের বার্তা')}><Part title={t('নতুন বার্তা')}><StudentPick value={who} set={(x) => { setWho(''); go(`/talk/${x}`) }} /></Part>{last.length ? <Part><ul className="lines">{last.map(({ s, x }) => <li key={s.uuid}><a {...to(`/talk/${s.uuid}`)}><Face s={s} /><span><b>{s.name}</b><small>{enrolled(s.uuid).map((o) => groupName(o.g)).join(', ')} · {moment(x.at ?? x.created_at)}</small><small>{x.body.slice(0, 90)}</small></span>{x.side === 'home' && <Mark is="mid">{t('উত্তর বাকি')}</Mark>}</a></li>)}</ul></Part> : <Empty icon="message" title={t('এখনো কোনো বার্তা নেই')} />}</Page>
}
export function Lines({ list, me, gone }: { list: Row[]; me: string; gone?: (x: Row) => void }) {
  return <ul className="talk">{list.map((x) => <li key={x.uuid} className={x.by === me || (x.mine ?? false) ? 'mine' : ''}><small>{x.by_name ?? t('আমি')} · {x.wait ? t('পাঠানো হচ্ছে') : moment(x.at ?? x.created_at)}{gone && <> <button className="link" onClick={() => gone(x)} aria-label={t('মুছুন')}><Icon name="trash" size={15} /></button></>}</small><p>{x.body}</p><Photo id={x.file} /></li>)}</ul>
}
export function Write({ send, student, hint }: { send: (d: Row) => Promise<unknown>; student?: string; hint?: string }) {
  const [body, setBody] = useState(''), [file, setFile] = useState<string | null>(null), [id, setId] = useState(uuid()), { run, busy } = useDo()
  return <div className="stick"><div className="write grow"><Area rows={2} aria-label={t('বার্তা')} placeholder={hint ?? t('বার্তা লিখুন')} value={body} set={setBody} /><Btn kind="main" icon="send" aria-label={t('পাঠান')} busy={busy} disabled={!body.trim()} onClick={async () => { if (await run(async () => { await send({ uuid: id, body: body.trim(), file }); return true })) { setBody(''); setFile(null); setId(uuid()) } }} /></div><FilePick value={file} set={setFile} subject="talk" owner={id} student={student} /></div>
}
const sorted = (list: Row[]) => [...list].sort((a, b) => (a.at ?? a.created_at ?? '~').localeCompare(b.at ?? b.created_at ?? '~'))
export function Talk({ id }: { id?: string }) {
  const { me, can, set } = useMe(), s = one('students', id), list = sorted(by('talks', 'student').get(id ?? '') ?? [])
  if (!s) return <Page title={t('বার্তা')} up="/talks"><Empty icon="message" title={t('{student} পাওয়া যায়নি')} /></Page>
  return <Page title={t('{0}-এর অভিভাবক', s.name)} up="/talks" sub={t('অভিভাবক {0} থেকে {1} পর্যন্ত লিখতে পারেন। {head} এই বার্তা দেখতে পারেন।', n(set.talk_from), n(set.talk_to))}>{list.length ? <Lines list={list} me={me.member.uuid} /> : <Empty icon="message" title={t('প্রথম বার্তা লিখুন')} />}{can('teach', 'notice') && <Write student={s.uuid} send={(d) => act('talk.write', { ...d, student: s.uuid })} />}</Page>
}
/** Questions of a batch, open for all in it. */
export function Qna({ id }: { id?: string }) {
  const m = useMe(), { me, can } = m, list = me.member.role === 'teacher' ? mine(me.member.uuid) : groups(), g = one('groups', id), [open, setOpen] = useState<string | null>(null), { run } = useDo(), { ask } = useOver(), talks = all('talks').filter((x) => x.group)
  if (!g) return <Page title={t('প্রশ্নোত্তর')}>{list.length ? <Part><ul className="lines">{list.map((x) => { const q = talks.filter((y) => y.group === x.uuid && !y.thread), left = q.filter((y) => !talks.some((z) => z.thread === y.uuid && z.side === 'staff')).length; return <li key={x.uuid}><a {...to(`/qna/${x.uuid}`)}><span><b>{groupName(x)}</b><small>{t('{0}টি প্রশ্ন', n(q.length))}</small></span>{left > 0 && <Mark is="mid">{t('{0}টির উত্তর বাকি', n(left))}</Mark>}</a></li> })}</ul></Part> : <Empty icon="message" title={t('কোনো {group} নেই')} />}</Page>
  const here = talks.filter((x) => x.group === g.uuid), qs = sorted(here.filter((x) => !x.thread)).reverse(), gone = can('approve') ? async (x: Row) => { if (await ask(t('এই লেখা মুছবেন?'), t('মুছুন'), true)) await run(() => act('talk.gone', { talk: x.uuid })) } : undefined, cur = here.find((x) => x.uuid === open)
  return <Page title={t('প্রশ্নোত্তর')} up="/qna" sub={`${groupName(g)} · ${t('এই {group}-এর সবাই দেখে')}`}><Write hint={t('নতুন প্রশ্ন বা সবার জন্য কিছু লিখুন')} send={(d) => act('talk.write', { ...d, group: g.uuid })} />{qs.length ? <Questions qs={qs} here={here} open={setOpen} /> : <Empty icon="help" title={t('এখনো কোনো প্রশ্ন নেই')} />}{cur && <Sheet wide title={t('প্রশ্ন')} close={() => setOpen(null)}><Lines list={[cur, ...sorted(here.filter((x) => x.thread === cur.uuid))]} me={me.member.uuid} gone={gone} /><Write hint={t('উত্তর লিখুন')} send={(d) => act('talk.write', { ...d, group: g.uuid, thread: cur.uuid })} /></Sheet>}</Page>
}
export const Questions = ({ qs, here, open }: { qs: Row[]; here: Row[]; open: (id: string) => void }) => <Part><ul className="lines">{qs.map((q) => { const k = here.filter((x) => x.thread === q.uuid); return <li key={q.uuid}><button onClick={() => open(q.uuid)}><span><b>{q.body.slice(0, 160)}</b><small>{q.by_name} · {moment(q.at ?? q.created_at)}</small></span>{q.file && <Icon name="camera" size={18} />}<Mark is={k.some((x) => x.side === 'staff') ? 'good' : 'none'}>{t('{0}টি উত্তর', n(k.length))}</Mark></button></li> })}</ul></Part>
