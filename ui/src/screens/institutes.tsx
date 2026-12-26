import { useState } from 'react'
import { get, post } from '../lib/api'
import { useMe } from '../lib/me'
import { native } from '../lib/native'
import { go } from '../lib/route'
import { keepLogin, wipe } from '../lib/store'
import type { Row } from '../lib/types'
import { t } from '../lib/words'
import { Field, Text, Yes } from '../parts/form'
import { Icon } from '../parts/icons'
import { Asked, Btn, Mark, submit, useAsk, useDo } from '../parts/ui'

/** One owner, several institutes. Each has its own data, accounts and package. */
export function Institutes() {
  const { me, reload } = useMe(), a = useAsk(() => get('institutes'), []), { run, busy } = useDo()
  const [add, setAdd] = useState(false), [d, set] = useState<Row>({ name: '', phone: me.institute.phone ?? '', kinds: [] })
  const change = (id: string) => run(async () => { const r = await post('institutes/switch', { institute: id }); await wipe(true); if (r.key) await keepLogin(r.key); go('/', true); await reload() })
  return <div className="stack tight"><h3>{t('প্রতিষ্ঠান বদলান')}</h3><Asked of={a} lines={2}>{(x: Row) => <><ul className="lines">{x.institutes.map((o: Row) => <li key={o.uuid}><button className={o.here ? 'on' : ''} disabled={busy || o.here} onClick={() => void change(o.uuid)}><Icon name={o.here ? 'check' : 'swap'} /><span><b>{o.name}</b><small>{o.kinds.map((k: string) => me.kind_names[k][0]).join(', ')}{o.plan ? ` · ${o.plan}` : ''}</small></span>{!o.running && <Mark is="mid">{t('প্যাকেজ নেই')}</Mark>}</button></li>)}</ul>
    {add ? <form className="stack" onSubmit={submit(() => void run(async () => { const r = await post('institutes', d); if (!r.running) await native.open(me.plans_url.replace(/license=[^&]*/, 'new_license=1')); await change(r.institute); return r }, t('নতুন প্রতিষ্ঠান খোলা হয়েছে')))}><Field label={t('প্রতিষ্ঠানের নাম')} need><Text required value={d.name} set={(name) => set({ ...d, name })} /></Field><Field label={t('মোবাইল')} need><Text required type="tel" value={d.phone} set={(phone) => set({ ...d, phone })} /></Field><div className="ticks">{x.kinds.map((k: string) => <Yes key={k} value={d.kinds.includes(k)} set={(on) => set({ ...d, kinds: on ? [...d.kinds, k] : d.kinds.filter((y: string) => y !== k) })}>{t(me.kind_names[k][0])}</Yes>)}</div><small>{t('প্রতিটি প্রতিষ্ঠানের প্যাকেজ আলাদা।')}</small><Btn type="submit" kind="main" busy={busy} disabled={!d.kinds.length}>{t('খুলুন')}</Btn></form> : <Btn icon="plus" onClick={() => setAdd(true)}>{t('আরেকটি প্রতিষ্ঠান')}</Btn>}</>}</Asked></div>
}
